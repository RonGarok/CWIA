<?php
declare(strict_types=1);
function e(?string $v):string{return htmlspecialchars($v??'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function json_response(array $d,int $s=200):never{http_response_code($s);header('Content-Type: application/json; charset=utf-8');echo json_encode($d,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
function app_config():array{static $c=null;if($c!==null)return $c;$p=dirname(__DIR__).'/config/secrets.json';if(!is_file($p))$p=dirname(__DIR__).'/config/secrets.json.example';$c=json_decode((string)@file_get_contents($p),true)?:[];return $c;}
function csrf_token():string{if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf'];}
function require_csrf():void{$v=$_SERVER['HTTP_X_CSRF_TOKEN']??'';if(!is_string($v)||!hash_equals(csrf_token(),$v))json_response(['ok'=>false,'error'=>'Session expirée. Recharge la page.'],419);}
function current_user():?array{return $_SESSION['user']??null;}
function require_login():array{$u=current_user();if(!$u)json_response(['ok'=>false,'error'=>'Connexion requise.'],401);return $u;}
