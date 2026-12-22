<?php
declare(strict_types=1);
namespace Cloudnest;
interface TelegramSender { public function send(string $chatId,string $text): bool; }
final class Telegram implements TelegramSender {
 public function __construct(private readonly string $token) {}
 public function send(string $chatId,string $text): bool {
  if ($this->token==='' || !preg_match('/^-?\d{1,24}$/D',$chatId)) return false;
  $ch=curl_init('https://api.telegram.org/bot'.$this->token.'/sendMessage');
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['chat_id'=>$chatId,'text'=>$text],JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>8,CURLOPT_FOLLOWLOCATION=>false]);
  $result=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
  return $result!==false && $status===200;
 }
}
