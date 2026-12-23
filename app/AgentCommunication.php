<?php
declare(strict_types=1);

final class AgentCommunication {
    private static function roleForDepartment(string $department): string {
        return match($department) {
            'research'=>'research','engineering'=>'engineering','marketing'=>'marketing',
            'finance'=>'finance','quality'=>'quality',default=>'executive_director'
        };
    }
    public static function reviewLatest(int $projectId,int $userId,int $documentId,bool $replyToAuthor=true): array {
        $db=Database::connection();
        $q=$db->prepare('SELECT p.name,p.description,d.title,d.content,d.task_id FROM projects p JOIN project_documents d ON d.project_id=p.id WHERE p.id=? AND p.user_id=? AND d.id=?');
        $q->execute([$projectId,$userId,$documentId]);$item=$q->fetch();if(!$item)throw new InvalidArgumentException('Livrable introuvable.');
        $q=$db->prepare("SELECT id,department_id,name,role FROM project_agents WHERE project_id=? AND department_id<>COALESCE((SELECT department_id FROM tasks WHERE id=?),'') ORDER BY CASE WHEN department_id='quality' THEN 0 ELSE 1 END,id LIMIT 1");
        $q->execute([$projectId,$item['task_id']]);$reviewer=$q->fetch();if(!$reviewer)throw new RuntimeException('Aucun agent indépendant disponible pour la revue.');
        $q=$db->prepare('SELECT a.id,a.name,a.department_id,a.role FROM project_agents a JOIN tasks t ON t.agent_id=a.id WHERE t.id=? AND t.project_id=?');$q->execute([$item['task_id'],$projectId]);$author=$q->fetch();
        $models=OpenRouter::models(true);$reviewModel=OpenRouter::chooseModel('quality',$models);if(!$reviewModel)throw new RuntimeException('Aucun modèle de revue disponible.');
        $reviewMessages=[
          ['role'=>'system','content'=>'Tu es '.$reviewer['name'].', agent indépendant du département '.$reviewer['department_id'].' dans CWAI. Tu reçois le livrable d’un autre département. Fais une revue critique constructive : exactitude, cohérence, éléments manquants, risques, tests et corrections recommandées. Termine par VERDICT: APPROVED ou VERDICT: CHANGES_REQUESTED. Tu ne dois pas prétendre avoir exécuté des tests.'],
          ['role'=>'user','content'=>'Projet : '.$item['name']."\nContexte : ".$item['description']."\nLivrable à examiner : ".$item['title']."\n\n".$item['content']]
        ];
        $r=OpenRouter::chat($reviewModel['id'],$reviewMessages,1400);$review=(string)($r['choices'][0]['message']['content']??'');
        $db->prepare('INSERT INTO agent_messages(project_id,from_agent_id,to_agent_id,message_type,content) VALUES(?,?,?,?,?)')->execute([$projectId,$author['id']??null,$reviewer['id'],'REVIEW_REQUEST','Revue demandée pour le livrable : '.$item['title']]);
        $db->prepare('INSERT INTO agent_messages(project_id,from_agent_id,to_agent_id,message_type,content) VALUES(?,?,?,?,?)')->execute([$projectId,$reviewer['id'],$author['id']??null,'REVIEW_RESULT',$review]);
        $reply=$author ? 'Réponse de l’agent auteur différée pour économiser les quotas OpenRouter.' : 'L’agent auteur n’a pas pu être identifié ; revue enregistrée sans réponse.';
        $replyModel=null;
        if($author && $replyToAuthor){
            $replyModel=OpenRouter::chooseModel(self::roleForDepartment((string)$author['department_id']),$models);
            if($replyModel){
                $replyMessages=[
                  ['role'=>'system','content'=>'Tu es '.$author['name'].', agent du département '.$author['department_id'].' de CWAI. Un autre agent vient de réviser ton livrable. Réponds directement à ses remarques : distingue les points acceptés, ceux à clarifier et les corrections que tu proposes. Ne prétends pas avoir modifié le livrable ou exécuté des tests.'],
                  ['role'=>'user','content'=>'Livrable : '.$item['title']."\n\nContenu initial :\n".$item['content']."\n\nRevue reçue de ".$reviewer['name']." :\n".$review]
                ];
                $rr=OpenRouter::chat($replyModel['id'],$replyMessages,1100);$reply=(string)($rr['choices'][0]['message']['content']??$reply);
                $db->prepare('INSERT INTO agent_messages(project_id,from_agent_id,to_agent_id,message_type,content) VALUES(?,?,?,?,?)')->execute([$projectId,$author['id'],$reviewer['id'],'REVIEW_REPLY',$reply]);
            }
        }
        return ['reviewer'=>$reviewer['name'],'author'=>$author['name']??'Agent auteur','department'=>$reviewer['department_id'],'model'=>$reviewModel['id'],'review'=>$review,'reply'=>$reply,'reply_model'=>$replyModel['id']??null];
    }
    public static function messages(int $projectId,int $userId): array {
        $q=Database::connection()->prepare('SELECT p.id FROM projects p WHERE p.id=? AND p.user_id=?');$q->execute([$projectId,$userId]);if(!$q->fetch())throw new InvalidArgumentException('Projet introuvable.');
        $db=Database::connection();$q=$db->prepare('SELECT m.id,m.message_type,m.content,m.created_at,a.name AS from_agent,b.name AS to_agent FROM agent_messages m LEFT JOIN project_agents a ON a.id=m.from_agent_id LEFT JOIN project_agents b ON b.id=m.to_agent_id WHERE m.project_id=? ORDER BY m.id DESC LIMIT 100');$q->execute([$projectId]);return array_reverse($q->fetchAll());
    }
}
