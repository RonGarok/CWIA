<?php
declare(strict_types=1);

final class GitHubApp {
    private static function cfg(): array { return app_config()['github'] ?? []; }
    private static function api(string $method,string $path,?array $payload=null,?string $token=null,bool $appAuth=false): array {
        $url='https://api.github.com'.(str_starts_with($path,'/')?$path:'/'.$path);
        $headers=['Accept: application/vnd.github+json','X-GitHub-Api-Version: 2022-11-28','User-Agent: CWAI'];
        if($token)$headers[]='Authorization: Bearer '.$token;
        $ch=curl_init($url);
        $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>25,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers];
        if($payload!==null){$opts[CURLOPT_POSTFIELDS]=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);$headers[]='Content-Type: application/json';$opts[CURLOPT_HTTPHEADER]=$headers;}
        curl_setopt_array($ch,$opts);$body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
        $data=json_decode((string)$body,true);
        if($body===false||$status<200||$status>=300)throw new RuntimeException('GitHub HTTP '.$status.' : '.($data['message']??$err?:'Erreur API GitHub.'));
        return is_array($data)?$data:[];
    }
    private static function appJwt(): string {
        $c=self::cfg();$id=trim((string)($c['app_id']??''));$pem=str_replace("\\n","\n",(string)($c['private_key']??''));
        if($id===''||$pem===''||!str_contains($pem,'PRIVATE KEY'))throw new RuntimeException('GitHub App non configurée : app_id et private_key requis.');
        $b64=static fn(string $v):string=>rtrim(strtr(base64_encode($v),'+/','-_'),'=');
        $now=time();$head=$b64(json_encode(['alg'=>'RS256','typ'=>'JWT']));$body=$b64(json_encode(['iat'=>$now-30,'exp'=>$now+540,'iss'=>$id]));
        $input=$head.'.'.$body;$key=openssl_pkey_get_private($pem);if(!$key)throw new RuntimeException('Clé privée GitHub invalide.');
        if(!openssl_sign($input,$sig,$key,OPENSSL_ALGO_SHA256))throw new RuntimeException('Impossible de signer le jeton GitHub.');
        return $input.'.'.$b64($sig);
    }
    private static function installationToken(int $installationId): array {
        $jwt=self::appJwt();$r=self::api('POST','/app/installations/'.$installationId.'/access_tokens',[], $jwt,true);
        return ['token'=>(string)$r['token'],'expires_at'=>(string)$r['expires_at']];
    }
    private static function encryptionKey(): string {
        $raw=(string)(self::cfg()['encryption_key']??'');
        if(strlen($raw)<32)throw new RuntimeException('Ajoute une github.encryption_key aléatoire de 32 caractères minimum dans secrets.json.');
        return hash('sha256',$raw,true);
    }
    private static function encrypt(string $value): string {
        $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($value,'aes-256-gcm',self::encryptionKey(),OPENSSL_RAW_DATA,$iv,$tag);
        if($cipher===false)throw new RuntimeException('Chiffrement du jeton GitHub impossible.');
        return base64_encode($iv.$tag.$cipher);
    }
    private static function decrypt(string $value): string {
        $raw=base64_decode($value,true);if($raw===false||strlen($raw)<29)throw new RuntimeException('Jeton GitHub enregistré invalide.');
        $plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::encryptionKey(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
        if($plain===false)throw new RuntimeException('Impossible de déchiffrer le jeton GitHub. Vérifie github.encryption_key.');
        return $plain;
    }
    public static function beginInstall(): string {
        $slug=trim((string)(self::cfg()['app_slug']??''));
        if($slug==='')throw new RuntimeException('Ajoute github.app_slug dans secrets.json.');
        $state=bin2hex(random_bytes(24));$_SESSION['github_install_state']=$state;
        return 'https://github.com/apps/'.rawurlencode($slug).'/installations/new?state='.rawurlencode($state);
    }
    public static function completeInstall(int $userId,int $installationId,string $state): void {
        $expected=(string)($_SESSION['github_install_state']??'');unset($_SESSION['github_install_state']);
        if($expected===''||!hash_equals($expected,$state))throw new RuntimeException('État de connexion GitHub invalide ou expiré.');
        $t=self::installationToken($installationId);$account=self::api('GET','/installation/repositories?per_page=1',null,$t['token']);
        $login=(string)($account['repositories'][0]['owner']['login']??'');
        $db=Database::connection();$q=$db->prepare('INSERT INTO github_installations(user_id,installation_id,account_login,token_encrypted,token_expires_at) VALUES(?,?,?,?,?) ON CONFLICT(user_id,installation_id) DO UPDATE SET account_login=excluded.account_login,token_encrypted=excluded.token_encrypted,token_expires_at=excluded.token_expires_at');
        $q->execute([$userId,$installationId,$login,self::encrypt($t['token']),$t['expires_at']]);
        self::syncRepositories($userId,$installationId,$t['token']);
    }
    private static function installation(int $userId,?int $installationId=null): array {
        $sql='SELECT * FROM github_installations WHERE user_id=?';$args=[$userId];if($installationId){$sql.=' AND installation_id=?';$args[]=$installationId;}$sql.=' ORDER BY id DESC LIMIT 1';
        $q=Database::connection()->prepare($sql);$q->execute($args);$row=$q->fetch();if(!$row)throw new RuntimeException('Aucune installation GitHub connectée à ce compte.');
        if(strtotime((string)$row['token_expires_at'])<time()+120){$t=self::installationToken((int)$row['installation_id']);$row['token_encrypted']=self::encrypt($t['token']);$row['token_expires_at']=$t['expires_at'];Database::connection()->prepare('UPDATE github_installations SET token_encrypted=?,token_expires_at=? WHERE id=?')->execute([$row['token_encrypted'],$row['token_expires_at'],$row['id']]);}
        $row['token']=self::decrypt($row['token_encrypted']);return $row;
    }
    public static function syncRepositories(int $userId,int $installationId): array {
        $inst=self::installation($userId,$installationId);$all=[];$page=1;
        do{$r=self::api('GET','/installation/repositories?per_page=100&page='.$page,null,$inst['token']);$items=$r['repositories']??[];foreach($items as $repo)$all[]=$repo;$page++;}while(count($items)===100&&$page<=10);
        $db=Database::connection();$q=$db->prepare('INSERT INTO github_repositories(user_id,installation_id,repository_id,full_name,default_branch,is_private,html_url) VALUES(?,?,?,?,?,?,?) ON CONFLICT(user_id,repository_id) DO UPDATE SET installation_id=excluded.installation_id,full_name=excluded.full_name,default_branch=excluded.default_branch,is_private=excluded.is_private,html_url=excluded.html_url');
        foreach($all as $r)$q->execute([$userId,$installationId,(int)$r['id'],$r['full_name'],$r['default_branch'],!empty($r['private'])?1:0,$r['html_url']??'']);
        return self::repositories($userId);
    }
    public static function repositories(int $userId): array {
        $q=Database::connection()->prepare('SELECT repository_id,full_name,default_branch,is_private,html_url FROM github_repositories WHERE user_id=? ORDER BY full_name');$q->execute([$userId]);return $q->fetchAll();
    }
    public static function attach(int $userId,int $projectId,int $repositoryId): void {
        $db=Database::connection();$q=$db->prepare('SELECT p.id FROM projects p WHERE p.id=? AND p.user_id=?');$q->execute([$projectId,$userId]);if(!$q->fetch())throw new InvalidArgumentException('Projet introuvable.');
        $q=$db->prepare('SELECT * FROM github_repositories WHERE repository_id=? AND user_id=?');$q->execute([$repositoryId,$userId]);$r=$q->fetch();if(!$r)throw new InvalidArgumentException('Dépôt GitHub non accessible.');
        $db->prepare('INSERT OR IGNORE INTO project_repositories(project_id,repository_id,full_name,default_branch) VALUES(?,?,?,?)')->execute([$projectId,$repositoryId,$r['full_name'],$r['default_branch']]);
    }
    public static function projectRepositories(int $userId,int $projectId): array {
        self::projectOwned($userId,$projectId);$q=Database::connection()->prepare('SELECT * FROM project_repositories WHERE project_id=? ORDER BY full_name');$q->execute([$projectId]);return $q->fetchAll();
    }
    private static function projectOwned(int $userId,int $projectId): void {
        $q=Database::connection()->prepare('SELECT id FROM projects WHERE id=? AND user_id=?');$q->execute([$projectId,$userId]);if(!$q->fetch())throw new InvalidArgumentException('Projet introuvable.');
    }
    private static function repoToken(int $userId,int $repositoryId): array {
        $q=Database::connection()->prepare('SELECT * FROM github_repositories WHERE repository_id=? AND user_id=?');$q->execute([$repositoryId,$userId]);$repo=$q->fetch();if(!$repo)throw new InvalidArgumentException('Dépôt non associé à ton compte.');
        return [$repo,self::installation($userId,(int)$repo['installation_id'])['token']];
    }
    public static function inspect(int $userId,int $projectId,int $repositoryId): array {
        self::projectOwned($userId,$projectId);$q=Database::connection()->prepare('SELECT 1 FROM project_repositories WHERE project_id=? AND repository_id=?');$q->execute([$projectId,$repositoryId]);if(!$q->fetch())throw new InvalidArgumentException('Ce dépôt ne fait pas partie du projet.');
        [$repo,$token]=self::repoToken($userId,$repositoryId);
        $branch=rawurlencode((string)$repo['default_branch']);$tree=self::api('GET','/repos/'.$repo['full_name'].'/git/trees/'.$branch.'?recursive=1',null,$token);
        $files=[];foreach(($tree['tree']??[]) as $item){if(($item['type']??'')==='blob')$files[]=['path'=>$item['path'],'size'=>$item['size']??0];if(count($files)>=250)break;}
        return ['repository'=>$repo['full_name'],'default_branch'=>$repo['default_branch'],'truncated'=>$tree['truncated']??false,'files'=>$files,'file_count'=>count($files)];
    }
    public static function readFile(int $userId,int $repositoryId,string $path): array {
        if($path===''||str_contains($path,'..')||str_starts_with($path,'/'))throw new InvalidArgumentException('Chemin de fichier invalide.');
        [$repo,$token]=self::repoToken($userId,$repositoryId);$r=self::api('GET','/repos/'.$repo['full_name'].'/contents/'.implode('/',array_map('rawurlencode',explode('/',$path))).'?ref='.rawurlencode($repo['default_branch']),null,$token);
        if(($r['type']??'')!=='file'||($r['encoding']??'')!=='base64')throw new RuntimeException('Ce contenu ne peut pas être lu comme fichier texte.');
        $content=base64_decode(preg_replace('/\s+/','',(string)$r['content']),true);if($content===false||preg_match('//u',$content)!==1)throw new RuntimeException('Ce fichier n’est pas un texte UTF-8 lisible.');
        if(strlen($content)>300000)throw new RuntimeException('Fichier trop volumineux pour une analyse directe.');
        return ['path'=>$path,'content'=>$content,'sha'=>$r['sha']??null,'size'=>strlen($content)];
    }
    public static function createPullRequest(int $userId,int $repositoryId,array $payload): array {
        [$repo,$token]=self::repoToken($userId,$repositoryId);$files=$payload['files']??[];
        if(!is_array($files)||!count($files)||count($files)>20)throw new InvalidArgumentException('La demande doit contenir entre 1 et 20 fichiers.');
        $seen=[];foreach($files as $file){$path=(string)($file['path']??'');$content=(string)($file['content']??'');if($path===''||str_contains($path,'..')||str_starts_with($path,'/')||str_contains($path,"\\")||strlen($content)>500000||preg_match('//u',$content)!==1)throw new InvalidArgumentException('Fichier de modification invalide ou trop volumineux.');if(isset($seen[$path]))throw new InvalidArgumentException('Un même fichier apparaît plusieurs fois.');$seen[$path]=true;}
        $branch='cwai/'.date('Ymd-His').'-'.bin2hex(random_bytes(3));$base=$repo['default_branch'];
        $ref=self::api('GET','/repos/'.$repo['full_name'].'/git/ref/heads/'.str_replace('%2F','/',rawurlencode($base)),null,$token);
        self::api('POST','/repos/'.$repo['full_name'].'/git/refs',['ref'=>'refs/heads/'.$branch,'sha'=>$ref['object']['sha']],$token);
        foreach($files as $file){
            $path=(string)($file['path']??'');$content=(string)($file['content']??'');
            if($path===''||str_contains($path,'..')||str_starts_with($path,'/')||strlen($content)>500000)throw new InvalidArgumentException('Fichier de modification invalide ou trop volumineux.');
            $existing=null;try{$existing=self::api('GET','/repos/'.$repo['full_name'].'/contents/'.implode('/',array_map('rawurlencode',explode('/',$path))).'?ref='.rawurlencode($branch),null,$token);}catch(Throwable $e){}
            $body=['message'=>'CWAI: '.$path,'content'=>base64_encode($content),'branch'=>$branch];if($existing&&isset($existing['sha']))$body['sha']=$existing['sha'];
            self::api('PUT','/repos/'.$repo['full_name'].'/contents/'.implode('/',array_map('rawurlencode',explode('/',$path))),$body,$token);
        }
        $pr=self::api('POST','/repos/'.$repo['full_name'].'/pulls',['title'=>substr((string)($payload['title']??'Proposition CWAI'),0,240),'body'=>substr((string)($payload['body']??'Modifications préparées par CWAI. À vérifier avant fusion.'),0,60000),'head'=>$branch,'base'=>$base],$token);
        return ['number'=>$pr['number']??null,'html_url'=>$pr['html_url']??null,'branch'=>$branch];
    }
}
