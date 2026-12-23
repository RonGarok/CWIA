<?php
declare(strict_types=1);

final class OpenRouter {
    private static ?array $modelCache = null;

    private static function cfg(): array {
        return app_config()['openrouter'] ?? [];
    }

    private static function key(): string {
        return trim((string)(self::cfg()['api_key'] ?? ''));
    }

    public static function models(bool $free = true): array {
        if (self::$modelCache !== null) {
            return $free ? self::$modelCache : self::$modelCache;
        }

        $key = self::key();
        if (!$key || str_contains($key, 'REPLACE_ME')) return [];

        $ch = curl_init('https://openrouter.ai/api/v1/models');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$key, 'Accept: application/json']
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $status !== 200) {
            error_log('CWAI OpenRouter models HTTP '.$status.': '.$error);
            return [];
        }

        $decoded = json_decode((string)$body, true);
        $models = is_array($decoded) ? ($decoded['data'] ?? []) : [];
        $models = array_values(array_filter($models, static function ($m) {
            $id = strtolower((string)($m['id'] ?? ''));
            $name = strtolower((string)($m['name'] ?? ''));
            if (!str_ends_with($id, ':free')) return false;
            if (preg_match('/embed|rerank|transcrib|speech|audio|decision|toolcall|raven|span-01/', $id.' '.$name)) return false;
            $arch = $m['architecture'] ?? [];
            $inputs = $arch['input_modalities'] ?? ['text'];
            $outputs = $arch['output_modalities'] ?? ['text'];
            return in_array('text', $inputs, true) && in_array('text', $outputs, true);
        }));

        usort($models, static fn($a, $b) => (int)($b['context_length'] ?? 0) <=> (int)($a['context_length'] ?? 0));
        self::$modelCache = $models;
        return $models;
    }

    public static function chooseModel(string $role, array $models): ?array {
        if (!$models) return null;
        $cfg = json_decode((string)file_get_contents(dirname(__DIR__).'/config/ai_models.json'), true) ?: [];
        $rc = $cfg['roles'][$role] ?? [];
        $terms = $rc['capabilities'] ?? [];

        foreach (($rc['preferred_models'] ?? []) as $id) {
            foreach ($models as $m) if (($m['id'] ?? '') === $id) return $m;
        }

        $best = null;
        $scoreBest = -1;
        foreach ($models as $m) {
            $text = strtolower(($m['id'] ?? '').' '.($m['name'] ?? ''));
            $score = 0;
            foreach ($terms as $t) {
                if ($t === 'coding' && preg_match('/code|coder|codestral|deepseek/', $text)) $score += 5;
                if ($t === 'reasoning' && preg_match('/reason|r1|qwq|thinking|deepseek/', $text)) $score += 4;
                if ($t === 'writing' && preg_match('/llama|mistral|gemma|qwen/', $text)) $score += 2;
                if ($t === 'creativity' && preg_match('/claude|gemini|llama|mistral/', $text)) $score += 2;
                if (in_array($t, ['analysis','research','planning','technical','long_context','fact_check','math'], true)) {
                    $score += min(3, (int)(($m['context_length'] ?? 0) / 32768));
                }
            }
            if ($score > $scoreBest) {
                $scoreBest = $score;
                $best = $m;
            }
        }
        return $best ?? $models[0];
    }

    public static function reserveFreeQuota(): void {
        $cfg = json_decode((string)file_get_contents(dirname(__DIR__).'/config/ai_models.json'), true) ?: [];
        $minute = max(1, (int)($cfg['quota_guard']['requests_per_minute'] ?? 4));
        $day = max(1, (int)($cfg['quota_guard']['requests_per_24h'] ?? 30));
        $now = time();
        $db = Database::connection();

        // Serialize quota checks across concurrent PHP requests (SQLite).
        $db->exec('BEGIN IMMEDIATE');
        try {
            $db->prepare('DELETE FROM openrouter_requests WHERE created_at < ?')->execute([$now - 86400]);
            $q = $db->prepare('SELECT COUNT(*) FROM openrouter_requests WHERE created_at > ?');
            $q->execute([$now - 60]);
            $perMinute = (int)$q->fetchColumn();
            $q->execute([$now - 86400]);
            $perDay = (int)$q->fetchColumn();

            if ($perMinute >= $minute) {
                throw new RuntimeException('Limite de sécurité CWAI atteinte. Attends une minute avant de relancer.');
            }
            if ($perDay >= $day) {
                throw new RuntimeException('Limite quotidienne CWAI atteinte. Tes missions sont conservées ; réessaie demain ou augmente prudemment le quota.');
            }

            $db->prepare('INSERT INTO openrouter_requests(created_at) VALUES(?)')->execute([$now]);
            $db->exec('COMMIT');
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->exec('ROLLBACK');
            else {
                try { $db->exec('ROLLBACK'); } catch (Throwable $ignored) {}
            }
            throw $e;
        }
    }

    private static function request(string $model, array $messages, int $maxTokens): array {
        $key = self::key();
        $c = self::cfg();
        $headers = [
            'Authorization: Bearer '.$key,
            'Content-Type: application/json',
            'Accept: application/json'
        ];
        if (!empty($c['site_url'])) $headers[] = 'HTTP-Referer: '.$c['site_url'];
        if (!empty($c['app_name'])) $headers[] = 'X-Title: '.$c['app_name'];

        $responseHeaders = [];
        $ch = curl_init('https://openrouter.ai/api/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                'model' => $model,
                'messages' => $messages,
                'max_tokens' => $maxTokens,
                'stream' => false
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 12,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_HEADERFUNCTION => static function ($curl, $line) use (&$responseHeaders) {
                $length = strlen($line);
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                return $length;
            }
        ]);

        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            throw new RuntimeException('Connexion à OpenRouter impossible : '.$curlError);
        }

        $data = json_decode((string)$body, true);
        if ($status >= 200 && $status < 300 && is_array($data)) return $data;

        $message = (string)($data['error']['message'] ?? 'Erreur fournisseur sans détail.');
        $retryAfter = null;
        if (isset($responseHeaders['retry-after']) && is_numeric($responseHeaders['retry-after'])) {
            $retryAfter = max(0, (int)$responseHeaders['retry-after']);
        }

        if ($status === 429) {
            // Do not hammer the provider: try one alternate free model, then stop.
            throw new RuntimeException('OPENROUTER_HTTP_429 retry_after='.($retryAfter !== null ? $retryAfter : 1).' : OpenRouter limite temporairement les requêtes.');
        }

        if ($status === 401 || $status === 403) {
            throw new RuntimeException('OpenRouter refuse la clé API (HTTP '.$status.'). Vérifie la clé et ses autorisations.');
        }
        if ($status === 402) {
            throw new RuntimeException('OpenRouter indique que le crédit ou le budget disponible est insuffisant (HTTP 402). Aucun modèle payant ne sera utilisé automatiquement.');
        }
        if ($status === 404) {
            throw new RuntimeException('Le modèle OpenRouter sélectionné est indisponible (HTTP 404). Actualise le catalogue des modèles gratuits.');
        }
        throw new RuntimeException('OpenRouter HTTP '.$status.' : '.$message);
    }

    public static function chat(string $model, array $messages, int $maxTokens = 1200): array {
        $key = self::key();
        if (!$key || str_contains($key, 'REPLACE_ME')) throw new RuntimeException('Clé OpenRouter non configurée.');

        $models = self::models(true);
        $candidates = [$model];
        $maxFallbacks = max(0, min(2, (int)(self::cfg()['max_model_fallbacks'] ?? 1)));
        foreach ($models as $candidate) {
            $id = (string)($candidate['id'] ?? '');
            if ($id !== '' && !in_array($id, $candidates, true)) $candidates[] = $id;
            if (count($candidates) >= $maxFallbacks + 1) break;
        }

        $lastError = null;
        foreach ($candidates as $index => $candidate) {
            self::reserveFreeQuota();
            try {
                return self::request($candidate, $messages, $maxTokens);
            } catch (RuntimeException $e) {
                $lastError = $e;
                $message = $e->getMessage();
                // Respect the provider cooldown before attempting one alternate free model.
                if (str_contains($message, 'OPENROUTER_HTTP_429')) {
                    preg_match('/retry_after=(\\d+)/', $message, $match);
                    $wait = isset($match[1]) ? (int)$match[1] : 1;
                    if ($wait > 5 || $index >= count($candidates) - 1) {
                        throw new RuntimeException('OpenRouter applique une limite temporaire (HTTP 429). '.($wait > 5 ? 'Réessaie dans '.$wait.' seconde(s).' : 'Attends 30 à 60 secondes avant de relancer.'));
                    }
                    sleep(max(1, $wait));
                } elseif (str_contains($message, 'HTTP 404')) {
                    if ($index >= count($candidates) - 1) throw $e;
                } else {
                    throw $e;
                }
                if ($index >= count($candidates) - 1) throw $e;
                error_log('CWAI OpenRouter fallback from '.$candidate.' after '.$message);
            }
        }
        throw $lastError ?? new RuntimeException('Aucun modèle OpenRouter utilisable.');
    }
}
