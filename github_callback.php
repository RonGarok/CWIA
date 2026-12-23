<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
try {
    $user=current_user();if(!$user)throw new RuntimeException('Connecte-toi à CWAI avant de connecter GitHub.');
    $installationId=(int)($_GET['installation_id']??0);$state=(string)($_GET['state']??'');
    if($installationId<1||$state==='')throw new RuntimeException('Retour GitHub incomplet.');
    GitHubApp::completeInstall((int)$user['id'],$installationId,$state);
    header('Location: index.php?github=connected');exit;
} catch(Throwable $e) {
    error_log('CWAI GitHub callback: '.$e->getMessage());
    http_response_code(400);header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><title>Connexion GitHub</title><body style="font:16px system-ui;max-width:680px;margin:10vh auto;padding:24px;background:#111;color:#eee"><h1>Connexion GitHub impossible</h1><p>'.htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8').'</p><a style="color:#9ac2ff" href="index.php">Retour à CWAI</a></body></html>';
}
