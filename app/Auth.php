<?php
declare(strict_types=1);
final class Auth {
 public static function register(string $name,string $email,string $password):array{
  $name=trim($name);$email=strtolower(trim($email));
  if(mb_strlen($name)<2||mb_strlen($name)>60)throw new InvalidArgumentException('Nom invalide (2 à 60 caractères).');
  if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Adresse e-mail invalide.');
  if(strlen($password)<10||strlen($password)>200)throw new InvalidArgumentException('Mot de passe : 10 caractères minimum.');
  $db=Database::connection();$q=$db->prepare('INSERT INTO users(email,password_hash,display_name) VALUES(?,?,?)');
  try{$q->execute([$email,password_hash($password,PASSWORD_DEFAULT),$name]);}catch(PDOException $e){if(str_contains(strtolower($e->getMessage()),'unique'))throw new InvalidArgumentException('Cette adresse possède déjà un compte.');throw $e;}
  $id=(int)$db->lastInsertId();self::sendCode($id,$email);return ['id'=>$id,'email'=>$email];
 }
 public static function sendCode(int $id,string $email):void{
  $db=Database::connection();$last=$db->prepare("SELECT CAST(strftime('%s',created_at) AS INTEGER) FROM email_codes WHERE user_id=? ORDER BY id DESC LIMIT 1");$last->execute([$id]);$previous=$last->fetchColumn();if($previous&&(int)$previous>time()-60)throw new RuntimeException('Attends une minute avant de demander un nouveau code.');$db->prepare('DELETE FROM email_codes WHERE user_id=?')->execute([$id]);$code=(string)random_int(100000,999999);
  $db->prepare('INSERT INTO email_codes(user_id,code_hash,expires_at) VALUES(?,?,?)')->execute([$id,password_hash($code,PASSWORD_DEFAULT),time()+600]);
  $html='<div style="font-family:Arial,sans-serif;max-width:520px;margin:auto;color:#20242c"><h1>CWAI</h1><p>Ton code de vérification :</p><p style="font-size:32px;font-weight:bold;letter-spacing:8px">'.$code.'</p><p>Ce code expire dans 10 minutes.</p></div>';
  if(!BrevoMailer::send($email,'Ton code de vérification CWAI',$html))throw new RuntimeException('Compte créé, mais e-mail non envoyé. Configure Brevo et vérifie son adresse expéditeur.');
 }
 public static function verify(string $email,string $code):void{
  $db=Database::connection();$q=$db->prepare('SELECT u.id,u.email,u.display_name,c.id code_id,c.code_hash,c.expires_at,c.attempts FROM users u JOIN email_codes c ON c.user_id=u.id WHERE u.email=? ORDER BY c.id DESC LIMIT 1');$q->execute([strtolower(trim($email))]);$r=$q->fetch();
  if(!$r||(int)$r['expires_at']<time()||(int)$r['attempts']>=5)throw new InvalidArgumentException('Code invalide ou expiré.');
  $db->prepare('UPDATE email_codes SET attempts=attempts+1 WHERE id=?')->execute([$r['code_id']]);
  if(!password_verify($code,$r['code_hash']))throw new InvalidArgumentException('Code invalide ou expiré.');
  $db->prepare('UPDATE users SET verified_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$r['id']]);$db->prepare('DELETE FROM email_codes WHERE user_id=?')->execute([$r['id']]);
  self::startSession($r);
 }
 public static function login(string $email,string $password):void{
  $q=Database::connection()->prepare('SELECT id,email,password_hash,display_name,verified_at FROM users WHERE email=?');$q->execute([strtolower(trim($email))]);$u=$q->fetch();
  if(!$u||!password_verify($password,$u['password_hash']))throw new InvalidArgumentException('Identifiants incorrects.');
  if(!$u['verified_at'])throw new InvalidArgumentException('Adresse e-mail non vérifiée. Demande un nouveau code.');
  self::startSession($u);
 }
 private static function startSession(array $u):void{session_regenerate_id(true);$_SESSION['user']=['id'=>(int)$u['id'],'email'=>$u['email'],'display_name'=>$u['display_name']];}
}
