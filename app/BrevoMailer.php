<?php
declare(strict_types=1);
final class BrevoMailer {
 public static function send(string $to,string $subject,string $html):bool{
  $c=app_config()['brevo']??[];$key=trim((string)($c['api_key']??''));$sender=trim((string)($c['sender_email']??''));
  if(!$key||str_contains($key,'REPLACE_ME')||!filter_var($sender,FILTER_VALIDATE_EMAIL)){error_log('CWAI: Brevo non configuré.');return false;}
  $payload=['sender'=>['name'=>(string)($c['sender_name']??'CWAI'),'email'=>$sender],'to'=>[['email'=>$to]],'subject'=>$subject,'htmlContent'=>$html];
  $ch=curl_init('https://api.brevo.com/v3/smtp/email');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($payload),CURLOPT_HTTPHEADER=>['accept: application/json','api-key: '.$key,'content-type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15]);
  $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
  if($body===false||$status<200||$status>=300){error_log('CWAI Brevo HTTP '.$status.': '.(string)$body);return false;}return true;
 }
}
