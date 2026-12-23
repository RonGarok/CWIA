<?php
declare(strict_types=1);

final class ApprovalManager {
    public static function request(int $projectId,int $userId,string $type,string $title,string $description,array $payload): int {
        $q=Database::connection()->prepare('SELECT id FROM projects WHERE id=? AND user_id=?');$q->execute([$projectId,$userId]);if(!$q->fetch())throw new InvalidArgumentException('Projet introuvable.');
        $allowed=['github_pull_request'];if(!in_array($type,$allowed,true))throw new InvalidArgumentException('Type d’autorisation non pris en charge.');
        $q=Database::connection()->prepare("INSERT INTO approval_requests(project_id,user_id,request_type,title,description,payload_json,status) VALUES(?,?,?,?,?,?,'pending')");
        $q->execute([$projectId,$userId,$type,substr($title,0,180),substr($description,0,4000),json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);return (int)Database::connection()->lastInsertId();
    }
    public static function list(int $projectId,int $userId): array {
        $q=Database::connection()->prepare('SELECT p.id FROM projects p WHERE p.id=? AND p.user_id=?');$q->execute([$projectId,$userId]);if(!$q->fetch())throw new InvalidArgumentException('Projet introuvable.');
        $q=Database::connection()->prepare('SELECT * FROM approval_requests WHERE project_id=? ORDER BY id DESC LIMIT 100');$q->execute([$projectId]);return $q->fetchAll();
    }
    public static function decide(int $projectId,int $userId,int $approvalId,string $decision): array {
        if(!in_array($decision,['approved','rejected'],true))throw new InvalidArgumentException('Décision invalide.');
        $db=Database::connection();$q=$db->prepare("UPDATE approval_requests SET status='processing' WHERE id=? AND project_id=? AND user_id=? AND status='pending'");$q->execute([$approvalId,$projectId,$userId]);
        if(!$q->rowCount())throw new InvalidArgumentException('Demande introuvable ou déjà traitée.');
        try {
            $q=$db->prepare('SELECT * FROM approval_requests WHERE id=?');$q->execute([$approvalId]);$row=$q->fetch();$result=null;
            if($decision==='approved'){
                $payload=json_decode($row['payload_json'],true)?:[];
                if($row['request_type']==='github_pull_request')$result=GitHubApp::createPullRequest($userId,(int)($payload['repository_id']??0),$payload);
            }
            $db->prepare("UPDATE approval_requests SET status=?,decision_result=?,decided_at=CURRENT_TIMESTAMP WHERE id=? AND status='processing'")->execute([$decision,$result?json_encode($result,JSON_UNESCAPED_SLASHES):null,$approvalId]);
            return ['status'=>$decision,'result'=>$result];
        } catch(Throwable $e) {
            $db->prepare("UPDATE approval_requests SET status='pending' WHERE id=? AND status='processing'")->execute([$approvalId]);
            throw $e;
        }
    }
}
