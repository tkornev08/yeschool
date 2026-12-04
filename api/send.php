<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('X-Robots-Tag: noindex, nofollow');
function answer(int $code,string $message,bool $ok=false): never {http_response_code($code);echo json_encode(['ok'=>$ok,'message'=>$message],JSON_UNESCAPED_UNICODE);exit;}
function unavailable(): never {answer(503,'Отправка заявок пока недоступна. Позвоните в студию или напишите ВКонтакте.');}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');answer(405,'Используйте POST.');}
if((int)($_SERVER['CONTENT_LENGTH']??0)>16000)answer(413,'Слишком большой запрос.');
if(!preg_match('~^(multipart/form-data|application/x-www-form-urlencoded)(?:;|$)~i',$_SERVER['CONTENT_TYPE']??''))answer(415,'Неподдерживаемый формат запроса.');
if(($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='cross-site')answer(403,'Недопустимый источник запроса.');
function field(string $key,int $max):string{$v=$_POST[$key]??'';if(!is_string($v)||!preg_match('//u',$v))answer(422,'Проверьте поля формы.');$v=trim($v);if(preg_match_all('/./us',$v)>$max||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v))answer(422,'Проверьте длину и содержание полей.');return $v;}
if(field('website',120)!=='')answer(422,'Не удалось обработать заявку.');
$name=field('name',80);$phone=field('phone',25);$language=field('language',50);$audience=field('audience',40);$format=field('format',50);$comment=field('comment',500);
if(field('consent',5)!=='yes')answer(422,'Необходимо согласие на обработку персональных данных.');
if(!preg_match('/\p{L}/u',$name)||preg_match('/[\r\n]/',$name))answer(422,'Введите корректное имя.');
$digits=preg_replace('/\D/','',$phone);if(!preg_match('/^[+\d\s().-]+$/D',$phone)||!preg_match('/^[78]\d{10}$/D',$digits))answer(422,'Введите российский номер из 11 цифр, начиная с +7 или 8.');$phone='+7'.substr($digits,1);
if(!in_array($language,['Английский','Китайский','Немецкий','Французский','Нужна помощь с выбором'],true)||!in_array($audience,['Дошкольник','Школьник','Подросток','Взрослый'],true)||!in_array($format,['Групповой','Индивидуальный','Онлайн','Пока не определились'],true))answer(422,'Выберите язык, аудиторию и формат из списка.');
// Closed by default. Configuration and rate state must be outside document root.
function privatePath(string $p):bool{$root=realpath($_SERVER['DOCUMENT_ROOT']??'');$real=realpath($p);return $root!==false&&$real!==false&&$real!==$root&&!str_starts_with($real,$root.DIRECTORY_SEPARATOR);}
$configPath=getenv('YESCHOOL_CONFIG')?:dirname(__DIR__,2).'/yeschool-config.php';if(!is_file($configPath)||!privatePath($configPath))unavailable();
try{$cfg=require $configPath;}catch(Throwable){unavailable();}
if(!is_array($cfg)||($cfg['enabled']??false)!==true||($cfg['legal_approved']??false)!==true)unavailable();
$origin=$cfg['origin']??'';$requestOrigin=$_SERVER['HTTP_ORIGIN']??'';if(!is_string($origin)||!preg_match('~^https?://[^/]+$~D',$origin))unavailable();if($requestOrigin!==''&&$requestOrigin!==$origin)answer(403,'Недопустимый источник запроса.');
$to=$cfg['to']??'';$from=$cfg['from']??'';foreach([$to,$from]as$email)if(!is_string($email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n]/',$email))unavailable();
$secret=$cfg['rate_secret']??'';$dir=$cfg['rate_dir']??'';if(!is_string($secret)||strlen($secret)<32||!is_string($dir)||!is_dir($dir)||!privatePath($dir)||!is_writable($dir))unavailable();
// Only keyed hashes and expiry times; no plaintext IP or submission data.
$handle=@fopen($dir.'/rate.json','c+');if(!$handle||!flock($handle,LOCK_EX))unavailable();@chmod($dir.'/rate.json',0600);
$raw=stream_get_contents($handle,1000000);$state=json_decode($raw?:'{}',true);if(!is_array($state))$state=[];$now=time();foreach($state as$key=>$entry)if(!is_array($entry)||($entry['until']??0)<=$now)unset($state[$key]);
$ip=hash_hmac('sha256','ip:'.($_SERVER['REMOTE_ADDR']??'unknown'),$secret);$duplicate=hash_hmac('sha256','lead:'.json_encode([$name,$phone,$language,$audience,$format,$comment]),$secret);
if(count($state)>5000||($state[$ip]['count']??0)>=5||isset($state[$duplicate])){flock($handle,LOCK_UN);fclose($handle);header('Retry-After: 600');answer(429,'Слишком много запросов или заявка уже отправляется. Повторите позже либо свяжитесь по телефону.');}
$state[$ip]=['count'=>($state[$ip]['count']??0)+1,'until'=>$state[$ip]['until']??($now+600)];$state[$duplicate]=['until'=>$now+120];
function persist($h,array $s):bool{$json=json_encode($s);if($json===false)return false;rewind($h);return ftruncate($h,0)&&fwrite($h,$json)===strlen($json)&&fflush($h);}
$saved=persist($handle,$state);flock($handle,LOCK_UN);fclose($handle);if(!$saved)unavailable();
$body="Новая заявка YeSchool\nИмя: $name\nТелефон: $phone\nЯзык: $language\nДля кого: $audience\nФормат: $format\nКомментарий: $comment\nСогласие: да\nДата UTC: ".gmdate('c');$subject='Новая заявка YeSchool';$sent=false;
try{if(($cfg['transport']??'mail')==='smtp'){$autoload=$cfg['smtp']['autoload']??'';if(!is_string($autoload)||!is_file($autoload)||!privatePath($autoload))throw new RuntimeException('SMTP unavailable');require_once $autoload;$m=new \PHPMailer\PHPMailer\PHPMailer(true);$m->isSMTP();$m->Host=$cfg['smtp']['host'];$m->Port=(int)$cfg['smtp']['port'];$m->SMTPAuth=true;$m->Username=$cfg['smtp']['username'];$m->Password=$cfg['smtp']['password'];$m->SMTPSecure=($cfg['smtp']['encryption']??'tls')==='ssl'?'ssl':'tls';$m->Timeout=12;$m->CharSet='UTF-8';$m->setFrom($from,'YeSchool');$m->addAddress($to);$m->Subject=$subject;$m->Body=$body;$sent=$m->send();}elseif(($cfg['transport']??'mail')==='mail'){$sent=@mail($to,'=?UTF-8?B?'.base64_encode($subject).'?=',base64_encode($body),['From'=>$from,'MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'base64']);}}catch(Throwable){$sent=false;}
if(!$sent){$h=@fopen($dir.'/rate.json','c+');if($h&&flock($h,LOCK_EX)){$s=json_decode(stream_get_contents($h)?:'{}',true);if(is_array($s)){unset($s[$duplicate]);persist($h,$s);}flock($h,LOCK_UN);fclose($h);}answer(502,'Не удалось отправить заявку. Попробуйте позже, позвоните или напишите ВКонтакте.');}
answer(200,'Заявка принята почтовым сервисом.',true);
