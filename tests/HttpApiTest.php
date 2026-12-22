<?php
declare(strict_types=1);
use Cloudnest\Config;
use PHPUnit\Framework\TestCase;
final class HttpApiTest extends TestCase {
 private const ROOT='http://127.0.0.1/subscription-demo';private PDO $db;
 protected function setUp(): void {
  if(getenv('APP_ENV')!=='test' || !str_starts_with((string)getenv('DB_NAME'),'cloudnest_test'))throw new RuntimeException('Refusing to run outside an isolated test database');
  $this->db=Config::pdo();$this->db->exec('DELETE FROM reminders');$this->db->exec('DELETE FROM events');$this->db->exec('DELETE FROM accounts');$q=$this->db->prepare('INSERT INTO accounts(id,name,email,plan,usage_gb,billing_date) VALUES (?,?,?,?,?,?)');
  $q->execute(['test','Test Person','test@example.com','starter',50,(new DateTimeImmutable('today',new DateTimeZone('UTC')))->modify('+3 days')->format('Y-m-d')]);
 }
 private function request(string $method,string $path,?string $data=null,array $headers=[]): array {
  $ch=curl_init(self::ROOT.$path);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$headers),CURLOPT_TIMEOUT=>10]);if($data!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$data);$response=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);if($response===false)throw new RuntimeException('HTTP request failed');return [$status,$response];
 }
 public function testHttpRoutesAndValidation(): void {
  foreach(['/','/assets/style.css','/assets/app.js','/api/docs','/api/openapi.json','/api/plans','/api/accounts'] as $path){[$status]=$this->request('GET',$path);self::assertSame(200,$status,$path);}
  [$status,$body]=$this->request('GET','/api/accounts/test');self::assertSame(200,$status);self::assertSame('expiring',json_decode($body,true,512,JSON_THROW_ON_ERROR)['status']);
  [$status]=$this->request('POST','/api/accounts/test/chat','{broken');self::assertSame(422,$status);
  [$status]=$this->request('POST','/api/accounts/test/chat',json_encode(['action'=>str_repeat('x',31)]));self::assertSame(422,$status);
  [$status]=$this->request('POST','/api/accounts/unknown/chat','{"action":"renew"}');self::assertSame(404,$status);
  [$status,$body]=$this->request('POST','/api/accounts/test/chat','{"action":"message","message":"switch to pro"}');self::assertSame(200,$status);self::assertSame('pro',json_decode($body,true,512,JSON_THROW_ON_ERROR)['account']['plan']);
  [$status,$body]=$this->request('POST','/api/accounts/test/chat','{"action":"change_plan","plan":"starter"}');self::assertSame(200,$status);self::assertSame('starter',json_decode($body,true,512,JSON_THROW_ON_ERROR)['account']['plan']);
  [$status]=$this->request('POST','/api/internal/reminders','{}');self::assertSame(401,$status);
  [$status,$body]=$this->request('POST','/api/internal/reminders','{}',['X-Automation-Key: '.getenv('SUBSCRIPTION_AUTOMATION_TOKEN')]);self::assertSame(200,$status);self::assertSame(1,json_decode($body,true,512,JSON_THROW_ON_ERROR)['created']);
  [$status,$body]=$this->request('POST','/api/internal/reminders','{}',['X-Automation-Key: '.getenv('SUBSCRIPTION_AUTOMATION_TOKEN')]);self::assertSame(0,json_decode($body,true,512,JSON_THROW_ON_ERROR)['created']);
  [$status]=$this->request('POST','/api/telegram/webhook','{"message":{}}');self::assertSame(401,$status);
 }
 public function testConcurrentRenewalsAreSerialized(): void {
  $mh=curl_multi_init();$handles=[];for($i=0;$i<3;$i++){$ch=curl_init(self::ROOT.'/api/accounts/test/chat');curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'{"action":"renew"}',CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15]);curl_multi_add_handle($mh,$ch);$handles[]=$ch;}
  do{$status=curl_multi_exec($mh,$running);if($running)curl_multi_select($mh,1);}while($running && $status===CURLM_OK);
  foreach($handles as $ch){self::assertSame(200,curl_getinfo($ch,CURLINFO_RESPONSE_CODE));curl_multi_remove_handle($mh,$ch);curl_close($ch);}curl_multi_close($mh);
  [$status,$body]=$this->request('GET','/api/accounts/test');self::assertSame(200,$status);$expected=(new DateTimeImmutable('today',new DateTimeZone('UTC')))->modify('+93 days')->format('Y-m-d');self::assertSame($expected,json_decode($body,true,512,JSON_THROW_ON_ERROR)['billing_date']);
 }
}
