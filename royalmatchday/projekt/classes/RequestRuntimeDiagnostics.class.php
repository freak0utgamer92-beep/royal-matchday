<?php
/** Bounded, database-independent request breadcrumbs. Never replaces PHP error handlers. */
final class RequestRuntimeDiagnostics {
 private static bool $active=false;
 private static string $directory='', $id='', $phase='';
 private static float $start=0;
 private static int $events=0,$dropped=0;
 private static ?string $reserve=null;
 private static ?array $shutdownError=null;
 private static array $jobStarts=[], $jobs=[];
 private static int $jobOmitted=0;
 private const HEADER="<?php http_response_code(404); exit; ?>\n";
 private const MAX_BYTES=2097152;
 public static function start(string $root):void {
  if(self::$active)return;
  try {
   self::$directory=rtrim($root,'/\\').'/generated/diagnostics';
   if(is_file(self::$directory.'/DISABLED'))return;
   if(!is_dir(self::$directory)&&!@mkdir(self::$directory,0700,true)&&!is_dir(self::$directory))return;
   self::$id=bin2hex(random_bytes(8));self::$start=microtime(true);self::$phase='php_bootstrap';self::$events=0;self::$dropped=0;self::$jobStarts=self::$jobs=[];self::$jobOmitted=0;self::$shutdownError=null;self::$reserve=str_repeat(' ',131072);self::$active=true;
   register_shutdown_function([self::class,'shutdown']);
   self::write('start',['script'=>self::label($_SERVER['SCRIPT_NAME']??'cli'), 'method'=>in_array($_SERVER['REQUEST_METHOD']??'',['GET','POST','HEAD','OPTIONS'],true)?$_SERVER['REQUEST_METHOD']:'other']);
  } catch(Throwable $ignored){self::$active=false;}
 }
 private static function label($v):string {return substr(preg_replace('/[^A-Za-z0-9_\/\.:-]/','_',is_scalar($v)?(string)$v:''),0,160);}
 public static function id():string {return self::$id;}
 public static function stage(string $phase):void {
  if(!self::$active)return;
  self::$phase=self::label($phase);self::write('stage',[]);
 }
 public static function job(string $state,string $id,?Throwable $error=null):void {
  if(!self::$active)return;
  $state=in_array($state,['start','success','failed'],true)?$state:'unknown';self::$phase='job.'.$state;
  $data=['job'=>self::label($id)];
  $key=$data['job'];$now=microtime(true);
  if($state==='start'&&count(self::$jobStarts)<64)self::$jobStarts[$key]=$now;
  elseif(isset(self::$jobStarts[$key])){
   $duration=round(($now-self::$jobStarts[$key])*1000,2);unset(self::$jobStarts[$key]);
   if(count(self::$jobs)<64)self::$jobs[]=['job'=>$key,'state'=>$state,'duration_ms'=>$duration,'php_current_bytes'=>memory_get_usage(true)];else self::$jobOmitted++;
  }
  if($error){$data['exception']=self::label(get_class($error));$data['file']=basename($error->getFile());$data['line']=$error->getLine();$data['error_hash']=substr(hash('sha256',$error->getMessage()),0,20);}
  self::write('job',$data);
 }
 public static function shutdown():void {
  if(!self::$active)return;
  self::$reserve=null;self::$shutdownError=error_get_last();
  self::write('shutdown_begin',[]);
  // Appended after existing callbacks, including session writes; no end record if they stall/exit.
  register_shutdown_function([self::class,'finish']);
 }
 public static function finish():void {
  if(!self::$active)return;
  self::$reserve=null;$last=self::$shutdownError??error_get_last();$fatal=$last&&in_array($last['type'],[E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR,E_RECOVERABLE_ERROR],true);
  $data=['status'=>http_response_code()?:200,'peak_php_bytes'=>memory_get_peak_usage(true),'memory_limit'=>ini_get('memory_limit'),'max_execution_time'=>(int)ini_get('max_execution_time'),'fatal'=>(bool)$fatal,'slow'=>microtime(true)-self::$start>=2,'omitted_events'=>self::$dropped];
  if(self::$jobs||self::$jobStarts){$data['jobs']=self::$jobs;$data['unfinished_jobs']=array_keys(self::$jobStarts);$data['omitted_job_summaries']=self::$jobOmitted;}
  if($fatal){$message=(string)$last['message'];$data['error_type']=$last['type'];$data['file']=basename($last['file']);$data['line']=(int)$last['line'];$data['error_kind']=str_contains($message,'Allowed memory size')?'memory_limit':(str_contains($message,'Maximum execution time')?'time_limit':'php_fatal');}
  self::write('end',$data,true);self::$active=false;
 }
 private static function write(string $event,array $data,bool $final=false):void {
  if(!self::$active)return;
  if(!$final&&self::$events>=30){self::$dropped++;return;}
  $lock=null;
  try {
   $line=json_encode(['utc'=>gmdate('Y-m-d\TH:i:s\Z'),'request_id'=>self::$id,'event'=>$event,'phase'=>self::$phase,'elapsed_ms'=>round((microtime(true)-self::$start)*1000,2)]+$data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE|JSON_UNESCAPED_SLASHES)."\n";
   // Do not hold up website traffic waiting for another writer or disk lock.
   $lock=@fopen(self::$directory.'/runtime-requests.lock','c');
   if(!$lock||!@flock($lock,LOCK_EX|LOCK_NB)){self::$dropped++;return;}
   $path=self::$directory.'/runtime-requests.php';clearstatcache(true,$path);
   if(is_file($path)&&@filesize($path)>=self::MAX_BYTES){$archive=self::$directory.'/runtime-requests.previous.php';if(is_file($archive)&&!@unlink($archive)){self::$dropped++;return;}if(!@rename($path,$archive)){self::$dropped++;return;}}
   $new=!is_file($path)||@filesize($path)===0;
   if(@file_put_contents($path,($new?self::HEADER:'').$line,FILE_APPEND)===false){self::$dropped++;return;}
   if($new)@chmod($path,0600);self::$events++;
  }catch(Throwable $ignored){self::$dropped++;}
  finally{if(is_resource($lock)){@flock($lock,LOCK_UN);@fclose($lock);}}
 }
}
