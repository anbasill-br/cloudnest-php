<?php
declare(strict_types=1);
namespace Cloudnest;
final class Config {
 public static function get(string $name, string $default=''): string { $v=getenv($name); return $v===false ? $default : $v; }
 public static function pdo(): \PDO {
  $host=self::get('DB_HOST','db'); $port=self::get('DB_PORT','3306'); $database=self::get('DB_NAME','cloudnest');
  if (!preg_match('/^[A-Za-z0-9_.-]+$/D',$host) || !preg_match('/^[0-9]{1,5}$/D',$port) || !preg_match('/^[A-Za-z0-9_]+$/D',$database)) throw new \RuntimeException('Invalid database configuration');
  return new \PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4", self::get('DB_USER','cloudnest'), self::get('DB_PASSWORD'), [\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC,\PDO::ATTR_EMULATE_PREPARES=>false]);
 }
}
