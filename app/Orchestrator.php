<?php
declare(strict_types=1);

final class Orchestrator {
    private static function project(int $id, int $userId): array {
        $q=Database::connection()->prepare('SELECT * FROM projects WHERE id=? AND user_id=?');
        $q->execute([$id,$userId]); $p=$q->fetch();
        if(!$p) throw new InvalidArgumentException('Projet introuvable.');
        return $p;
    }
    private static function role(string $department): string {
        return match($department) {
            'research'=>'research', 'engineering'=>'engineering',
            'marketing'=>'marketing', 'finance'=>'finance',
            'quality'=>'quality', default=>'executive_director'
        };
    }
    private static function ask(string $role, array $messages, int $tokens=1800): array {
        $models=OpenRouter::models(true);
        $model=OpenRouter::chooseModel($role,$models);
        if(!$model) throw new RuntimeException('Aucun modèle gratuit compatible trouvé.');
        $r=OpenRouter::chat($model['id'],$messages,$tokens);
        $answer=$r['choices'][0]['message']['content']??'';
        if(!is_string($answer)||trim($answer)==='') throw new RuntimeException('Réponse IA vide.');
        return ['answer'=>$answer,'model'=>$model['id']];
    }
    private static function parse(string $text): array {
        $text=trim($text);
        $text=preg_replace('/^\x60\x60\x60(?:json)?\s*|\s*\x60\x60\x60$/i','',$text);
        $data=json_decode($text,true);
        if(!is_array($data)) throw new RuntimeException('Le plan généré est illisible. Réessaie.');
        return $data;
    }
    public static function launch(int $projectId,int $userId): array {
        $p=self::project($projectId,$userId);
        $departments=json_decode((string)file_get_contents(dirname(__DIR__).'/config/departments.json'),true)['departments']??[];
        if(!$departments) throw new RuntimeException('Aucun département configuré.');
        $db=Database::connection();
        $q=$db->prepare('SELECT COUNT(*) FROM tasks WHERE project_id=?');$q->execute([$projectId]);
        if((int)$q->fetchColumn()>0) throw new InvalidArgumentException('Un plan existe déjà pour ce projet.');
        $ids=implode(', ',array_column($departments,'id'));
        $prompt='Tu es la direction générale de CWAI. Construis un plan de lancement concret pour ce projet. '.
          'Réponds uniquement en JSON valide, sans Markdown, sous la forme '.
          '{"summary":"résumé","phase":"discovery","tasks":[{"department_id":"research","title":"mission","description":"détails","priority":2,"depends_on":[]}],"decisions":[{"title":"choix","description":"contexte"}]}. '.
          'Départements autorisés : '.$ids.'. Crée 5 à 10 tâches distinctes, dépendances par indices de tâches précédentes, priorité de 1 à 5. '.
          'Les actions externes, achats et décisions irréversibles exigent validation humaine. Ne prétends pas avoir fait des recherches. '.
          'Projet : '.$p['name'].'. '.$p['description'];
        $generated=self::ask('executive_director',[['role'=>'system','content'=>$prompt],['role'=>'user','content'=>'Établis le plan initial.']],2400);
        $plan=self::parse($generated['answer']);$tasks=$plan['tasks']??[];
        if(!is_array($tasks)||!count($tasks)) throw new RuntimeException('Aucune mission dans le plan.');
        $db->beginTransaction();
        try {
            $agentIds=[];
            foreach($departments as $d) {
                $dep=(string)$d['id'];$role=self::role($dep);
                $model=OpenRouter::chooseModel($role,OpenRouter::models(true));
                $names=array_merge([(string)($d['director']??'Directeur')],$d['agents']??[]);
                foreach($names as $name) {
                    $q=$db->prepare('INSERT OR IGNORE INTO project_agents(project_id,department_id,role,name,model_id) VALUES(?,?,?,?,?)');
                    $q->execute([$projectId,$dep,$role,$name,$model['id']??null]);
                }
                $q=$db->prepare('SELECT id FROM project_agents WHERE project_id=? AND department_id=? ORDER BY id LIMIT 1');
                $q->execute([$projectId,$dep]);$agentIds[$dep]=(int)$q->fetchColumn();
            }
            $created=0;
            foreach(array_slice($tasks,0,15) as $index=>$task) {
                if(!is_array($task)) continue;
                $dep=(string)($task['department_id']??'strategy');
                if(!isset($agentIds[$dep])) $dep='strategy';
                $title=trim((string)($task['title']??''));$desc=trim((string)($task['description']??''));
                if($title===''||$desc==='') continue;
                $priority=max(1,min(5,(int)($task['priority']??3)));
                $dependencies=array_values(array_filter(array_map('intval',$task['depends_on']??[]),fn($n)=>$n>=0&&$n<$index));
                $q=$db->prepare('INSERT INTO tasks(project_id,agent_id,title,description,department_id,priority,depends_on) VALUES(?,?,?,?,?,?,?)');
                $q->execute([$projectId,$agentIds[$dep],$title,$desc,$dep,$priority,json_encode($dependencies)]);$created++;
            }
            foreach(array_slice($plan['decisions']??[],0,10) as $decision) {
                if(!is_array($decision)) continue;
                $db->prepare('INSERT INTO project_decisions(project_id,title,description) VALUES(?,?,?)')
                  ->execute([$projectId,trim((string)($decision['title']??'Décision à prendre')),trim((string)($decision['description']??''))]);
            }
            $summary=trim((string)($plan['summary']??'Plan initial généré.'));
            $db->prepare('UPDATE projects SET status=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([substr((string)($plan['phase']??'discovery'),0,40),$projectId]);
            $db->prepare('INSERT INTO project_messages(project_id,role,content) VALUES(?,?,?)')
              ->execute([$projectId,'assistant',"Plan de projet créé.\n\n".$summary."\n\n".$generated['answer']]);
            $db->commit();
            return ['created_tasks'=>$created,'summary'=>$summary,'model'=>$generated['model']];
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    }
    public static function board(int $projectId,int $userId): array {
        self::project($projectId,$userId);$db=Database::connection();$out=[];
        foreach(['tasks','project_agents','project_decisions','project_documents','agent_messages'] as $table) {
            $q=$db->prepare('SELECT * FROM '.$table.' WHERE project_id=? ORDER BY id DESC LIMIT 100');
            $q->execute([$projectId]);$out[$table]=$q->fetchAll();
        }
        return $out;
    }
    public static function runNext(int $projectId,int $userId): array {
        $p=self::project($projectId,$userId);$db=Database::connection();
        $db->prepare("UPDATE tasks SET status='pending',updated_at=CURRENT_TIMESTAMP WHERE project_id=? AND status='running' AND updated_at < datetime('now','-20 minutes')")->execute([$projectId]);
        $q=$db->prepare("SELECT * FROM tasks WHERE project_id=? AND status='pending' ORDER BY priority ASC,id ASC");
        $q->execute([$projectId]);$tasks=$q->fetchAll();$chosen=null;
        foreach($tasks as $task) {
            $ready=true;$deps=json_decode($task['depends_on']??'[]',true)?:[];
            foreach($deps as $idx) {
                $qd=$db->prepare('SELECT status FROM tasks WHERE project_id=? ORDER BY id ASC LIMIT 1 OFFSET ?');
                $qd->execute([$projectId,(int)$idx]);$dep=$qd->fetch();
                if(!$dep||$dep['status']!=='done'){$ready=false;break;}
            }
            if($ready){$chosen=$task;break;}
        }
        if(!$chosen)return ['completed'=>true,'message'=>'Aucune mission immédiatement exécutable.'];
        $claim=$db->prepare("UPDATE tasks SET status='running',updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='pending'");$claim->execute([$chosen['id']]);
        if($claim->rowCount()!==1)throw new RuntimeException('Cette mission vient d’être prise en charge par un autre agent. Actualise le tableau.');
        try {
            $system='Tu es un agent spécialiste du département '.$chosen['department_id'].' de CWAI. Réalise précisément la mission. '.
              'Réponds en français avec analyse, résultat exploitable, hypothèses et points à vérifier. Ne prétends pas avoir exécuté une action externe.';
            $r=self::ask(self::role($chosen['department_id']),[
              ['role'=>'system','content'=>$system],
              ['role'=>'user','content'=>'Projet : '.$p['name'].'\nContexte : '.$p['description'].'\nMission : '.$chosen['title'].'\n'.$chosen['description']]
            ],2200);
            $db->beginTransaction();
            $db->prepare("UPDATE tasks SET status='done',result=?,updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$r['answer'],$chosen['id']]);
            $db->prepare('INSERT INTO project_documents(project_id,task_id,title,content,document_type) VALUES(?,?,?,?,?)')
              ->execute([$projectId,$chosen['id'],$chosen['title'],$r['answer'],'task_report']);
            $documentId=(int)$db->lastInsertId();
            $db->prepare('INSERT INTO agent_messages(project_id,from_agent_id,message_type,content) VALUES(?,?,?,?)')
              ->execute([$projectId,$chosen['agent_id'],'TASK_RESULT',$r['answer']]);
            $db->prepare('UPDATE projects SET updated_at=CURRENT_TIMESTAMP WHERE id=?')->execute([$projectId]);
            $db->commit();
            $communication=null;
            try {$communication=AgentCommunication::reviewLatest($projectId,$userId,$documentId,false);}
            catch(Throwable $reviewError){error_log('CWAI agent review: '.$reviewError->getMessage());}
            return ['completed'=>false,'task_id'=>(int)$chosen['id'],'title'=>$chosen['title'],'department'=>$chosen['department_id'],'model'=>$r['model'],'result'=>$r['answer'],'communication'=>$communication];
        } catch(Throwable $e) {
            if($db->inTransaction())$db->rollBack();
            $db->prepare("UPDATE tasks SET status='pending',updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$chosen['id']]);
            throw $e;
        }
    }
    public static function decide(int $projectId,int $userId,int $decisionId,string $status): void {
        self::project($projectId,$userId);
        if(!in_array($status,['approved','rejected'],true))throw new InvalidArgumentException('Décision invalide.');
        $q=Database::connection()->prepare("UPDATE project_decisions SET status=?,decided_at=CURRENT_TIMESTAMP WHERE id=? AND project_id=? AND status='pending'");
        $q->execute([$status,$decisionId,$projectId]);
        if(!$q->rowCount())throw new InvalidArgumentException('Décision introuvable ou déjà traitée.');
    }
}
