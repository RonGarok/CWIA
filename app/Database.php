<?php
declare(strict_types=1);
final class Database {
    private static ?PDO $pdo=null;
    public static function connection(): PDO {
        if(self::$pdo) return self::$pdo;
        $dir=dirname(__DIR__).'/storage';
        if(!is_dir($dir)) mkdir($dir,0770,true);
        $db=new PDO('sqlite:'.$dir.'/cwai.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $db->exec('PRAGMA foreign_keys=ON; PRAGMA journal_mode=WAL;');
        $db->exec("CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY AUTOINCREMENT,email TEXT NOT NULL UNIQUE COLLATE NOCASE,password_hash TEXT NOT NULL,display_name TEXT NOT NULL,verified_at TEXT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE IF NOT EXISTS email_codes(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,code_hash TEXT NOT NULL,expires_at INTEGER NOT NULL,attempts INTEGER NOT NULL DEFAULT 0,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE IF NOT EXISTS projects(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,name TEXT NOT NULL,description TEXT NOT NULL DEFAULT '',status TEXT NOT NULL DEFAULT 'discovery',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE IF NOT EXISTS project_messages(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,role TEXT NOT NULL,content TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE INDEX IF NOT EXISTS idx_projects_user ON projects(user_id,updated_at);
        CREATE INDEX IF NOT EXISTS idx_messages_project ON project_messages(project_id,id);
        CREATE TABLE IF NOT EXISTS openrouter_requests(id INTEGER PRIMARY KEY AUTOINCREMENT,created_at INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS project_agents(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,department_id TEXT NOT NULL,role TEXT NOT NULL,name TEXT NOT NULL,model_id TEXT NULL,status TEXT NOT NULL DEFAULT 'idle',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(project_id,department_id,role,name));
        CREATE TABLE IF NOT EXISTS tasks(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,agent_id INTEGER NULL REFERENCES project_agents(id) ON DELETE SET NULL,title TEXT NOT NULL,description TEXT NOT NULL,department_id TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',priority INTEGER NOT NULL DEFAULT 3,result TEXT NULL,depends_on TEXT NOT NULL DEFAULT '[]',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE IF NOT EXISTS agent_messages(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,from_agent_id INTEGER NULL REFERENCES project_agents(id) ON DELETE SET NULL,to_agent_id INTEGER NULL REFERENCES project_agents(id) ON DELETE SET NULL,message_type TEXT NOT NULL,content TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE IF NOT EXISTS project_documents(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,task_id INTEGER NULL REFERENCES tasks(id) ON DELETE SET NULL,title TEXT NOT NULL,content TEXT NOT NULL,document_type TEXT NOT NULL DEFAULT 'report',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP);
        CREATE TABLE IF NOT EXISTS project_decisions(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,title TEXT NOT NULL,description TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,decided_at TEXT NULL);
        CREATE INDEX IF NOT EXISTS idx_tasks_project ON tasks(project_id,status,priority);
        CREATE INDEX IF NOT EXISTS idx_agents_project ON project_agents(project_id,department_id);
        CREATE INDEX IF NOT EXISTS idx_agent_messages_project ON agent_messages(project_id,id);");
        $db->exec("CREATE TABLE IF NOT EXISTS github_installations(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,installation_id INTEGER NOT NULL,account_login TEXT NOT NULL DEFAULT '',token_encrypted TEXT NOT NULL,token_expires_at TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(user_id,installation_id));
        CREATE TABLE IF NOT EXISTS github_repositories(id INTEGER PRIMARY KEY AUTOINCREMENT,user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,installation_id INTEGER NOT NULL,repository_id INTEGER NOT NULL,full_name TEXT NOT NULL,default_branch TEXT NOT NULL,is_private INTEGER NOT NULL DEFAULT 0,html_url TEXT NOT NULL DEFAULT '',UNIQUE(user_id,repository_id));
        CREATE TABLE IF NOT EXISTS project_repositories(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,repository_id INTEGER NOT NULL,full_name TEXT NOT NULL,default_branch TEXT NOT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,UNIQUE(project_id,repository_id));
        CREATE TABLE IF NOT EXISTS approval_requests(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,request_type TEXT NOT NULL,title TEXT NOT NULL,description TEXT NOT NULL,payload_json TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'pending',decision_result TEXT NULL,created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,decided_at TEXT NULL);
        CREATE INDEX IF NOT EXISTS idx_github_repos_user ON github_repositories(user_id,full_name);
        CREATE INDEX IF NOT EXISTS idx_project_repos_project ON project_repositories(project_id);
        CREATE INDEX IF NOT EXISTS idx_approvals_project ON approval_requests(project_id,status,id);");
        self::$pdo=$db; return $db;
    }
}
