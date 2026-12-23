<?php
declare(strict_types=1);
final class OpenRouter {
 private static function cfg():array{return app_config()['openrouter']??[];}
 private static function key():string{return trim((string)(self::cfg()['api_key']??''));}
 public static function models(bool $free=true):array{
  $key=self::key();if(!$key||str_contains($key,'REPLACE_ME'))return [];
  $ch=curl_init('https://openrouter.ai/api/v1/models');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key]]);
  $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($body===false||$status!==200)return [];
  $models=json_decode($body,true)['data']??[];if($free)$models=array_values(array_filter($models,fn($m)=>str_ends_with((string)($m['id']??''),':free')));
  usort($models,fn($a,$b)=>(int)($b['context_length']??0)<=>(int)($a['context_length']??0));return $models;
 }
 public static function chooseModel(string $role,array $models):?array{
  if(!$models)return null;$cfg=json_decode((string)file_get_contents(dirname(__DIR__).'/config/ai_models.json'),true)?:[];$rc=$cfg['roles'][$role]??[];$terms=$rc['capabilities']??[];
  foreach(($rc['preferred_models']??[]) as $id)foreach($models as $m)if(($m['id']??'')===$id)return $m;
  $best=null;$scoreBest=-1;foreach($models as $m){$text=strtolower(($m['id']??'').' '.($m['name']??''));$score=0;
   foreach($terms as $t){if($t==='coding'&&preg_match('/code|coder|codestral|deepseek/',$text))$score+=5;if($t==='reasoning'&&preg_match('/reason|r1|qwq|thinking|deepseek/',$text))$score+=4;if($t==='writing'&&preg_match('/llama|mistral|gemma|qwen/',$text))$score+=2;if($t==='creativity'&&preg_match('/claude|gemini|llama|mistral/',$text))$score+=2;if(in_array($t,['analysis','research','planning','technical','long_context','fact_check','math'],true))$score+=min(3,(int)(($m['context_length']??0)/32768));}
   if($score>$scoreBest){$scoreBest=$score;$best=$m;}
  }return $best??$models[0];
 }
 public static function chat(string $model,array $messages,int $maxTokens=1200):array{
  $key=self::key();if(!$key||str_contains($key,'REPLACE_ME'))throw new RuntimeException('Clé OpenRouter non configurée.');$c=self::cfg();$headers=['Authorization: Bearer '.$key,'Content-Type: application/json'];
  if(!empty($c['site_url']))$headers[]='HTTP-Referer: '.$c['site_url'];if(!empty($c['app_name']))$headers[]='X-Title: '.$c['app_name'];
  $ch=curl_init('https://openrouter.ai/api/v1/chat/completions');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['model'=>$model,'messages'=>$messages,'max_tokens'=>$maxTokens,'stream'=>false]),CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>90]);
  $body=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$data=json_decode((string)$body,true);
  if($status<200||$status>=300)throw new RuntimeException('OpenRouter HTTP '.$status.' : '.($data['error']['message']??'Erreur fournisseur.'));
  return $data?:[];
 }
}
