<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
$pdo=Cloudnest\Config::pdo();
$pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(255) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$lock=$pdo->query("SELECT GET_LOCK('cloudnest_migrate',30)")->fetchColumn();if((int)$lock!==1)throw new RuntimeException('Migration lock unavailable');
try {
 foreach(glob(dirname(__DIR__).'/migrations/*.sql') as $file){
  $name=basename($file);$q=$pdo->prepare('SELECT 1 FROM schema_migrations WHERE version=?');$q->execute([$name]);if($q->fetchColumn())continue;
  $sql=file_get_contents($file);if($sql===false)throw new RuntimeException('Cannot read migration');
  foreach(explode(';',$sql) as $statement)if(trim($statement)!=='')$pdo->exec($statement);
  $q=$pdo->prepare('INSERT INTO schema_migrations(version) VALUES (?)');$q->execute([$name]);echo "Applied $name\n";
 }
}finally{$pdo->query("SELECT RELEASE_LOCK('cloudnest_migrate')");}
