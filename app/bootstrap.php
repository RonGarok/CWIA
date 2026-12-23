<?php
declare(strict_types=1);
require_once __DIR__.'/Database.php';require_once __DIR__.'/helpers.php';require_once __DIR__.'/BrevoMailer.php';require_once __DIR__.'/Auth.php';require_once __DIR__.'/OpenRouter.php';require_once __DIR__.'/Orchestrator.php';require_once __DIR__.'/GitHubApp.php';require_once __DIR__.'/AgentCommunication.php';require_once __DIR__.'/ApprovalManager.php';
$cfg=app_config();session_name(preg_replace('/[^A-Za-z0-9_-]/','',(string)($cfg['app']['session_name']??'CWAI_SESSION'))?:'CWAI_SESSION');
$https=!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off';session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
if(session_status()!==PHP_SESSION_ACTIVE)session_start();Database::connection();
