<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/
owsPro();						// Funktion owsPro als als oberste Definition zur Verf�gung stellen.
WebSoccer();					// Gekapselte Klasse WebSoccer				  zur Verf�gung stellen.
WebSoccer_functions();			// Gekapseelte Websoccer native Funktionen    zur Verf�gung stellen.
WebSoccer_class();				// gekapselte original WebSocccer Klasse	  zur Verf�gung stellne.
DbConnection();					// Gekapselte Klasse DbConnection			  zur Verf�gung stellen.
DbConnection_functions();		// Gekapseelte DbConnection native Funktionen zur Verf�gung stellen.
DbConnection_class();			// gekapselte original DbConnection Klasse	  zur Verf�gung stellne.
I18n();							// Gekapselte Klasse I18n			  		  zur Verf�gung stellen.
I18n_functions();				// Gekapseelte I18n native Funktionen 		  zur Verf�gung stellen.
I18n_class();					// gekapselte original I18nn Klasse	  		  zur Verf�gung stellne.
/**
 * Die Codeausf�hrung schneller machen, indem vorab die wichtigsten
 * Dateien im Opcache kompiliert vorliegen.
 * Es muss mindestens PHP 8.1 vorhanden sein!
 *
 * @author Rolf Joseph
 */
// Vorab-Compilierung nur, wenn OPcache verfügbar ist. (Ohne OPcache führt der Call sonst zu einem Fatal Error.)
if(!function_exists('owsPro') && function_exists('opcache_compile_file')) {
	@opcache_compile_file(__FILE__);
}
/**
 * Funktions-Kapselung der original Klasse, nativer PHP-Funktionen.
 * Dies wird durch den Konstrukt Funktion in einer Funktion realisiert.
 *
 * Wer �nderungen am Original vornimmt, muss z.B. die Kapselung der original
 * Vorlage kopieren und der einen neuen Namen z.B. MyWebSoccer_class vergeben
 * und durch einen Funktionsaufruf zur Verf�gung stellen.
 * So k�nnen Variationen einfach implementiert bzw. Fehler nachgegangen werden.
 *
 * @author Rolf Joseph
 */
// Funktion owsPro als als oberste Definition
function owsPro(){
// Gekapselte Klasse WebSoccer
function WebSoccer(){
// Gekapseelte Websoccer native Funktionen
function WebSoccer_functions(){
/**
 * Core variables for working as native PHP functions for all classes.
 *
 * @author Rolf Joseph
 */
class val{
	static $instance,$websoccer,$db,$i18n,$user,$skin,$pageId,$templateEngine,$_frontMessages,$_isAjaxRequest,$_contextParameters,$_absence,$_leagueId,$_type,$connection,$_queryCache,$lastSqlForDebug;}
/**
 * Core functions and application context state of the current request,
 * as native PHP functions, without to use a class of websoccer instance.
 *
 * @author Rolf Joseph
 */
function getUser(){
	if(val::$user==NULL)val::$user=new User();
	return val::$user;}
function getConfig($name,$default=null){
	global$conf;
    if ($name === 'players_aging') return 'birthday';
    if ($name === 'projectname') return trim((string)($conf['rmd_project_name']??'')) ?: 'Royal Matchday';
    if ($name === 'project_shortname') return trim((string)($conf['rmd_project_shortname']??'')) ?: 'RMD';
    if(!isset($conf[$name])){
		if($default!==null)return(string)$default;
		throw new Exception('Konfigurationseintrag wurde nicht gefunden: '.$name);
	}
	return(string)$conf[$name];}
function getAction($id){
	global$action;
	if(!isset($action[$id])) {
		// Fallback for stale/unwritable config cache: resolve from module.xml on demand.
		// Do NOT rely on cached config classes to be loaded.
		$aid = trim((string) $id);
		if (strlen($aid)) {
			$modulesDir = defined('FOLDER_MODULES') ? FOLDER_MODULES : (defined('BASE_FOLDER') ? (BASE_FOLDER . '/modules') : null);
			$cfgFile = defined('MODULE_CONFIG_FILENAME') ? MODULE_CONFIG_FILENAME : 'module.xml';
			if ($modulesDir && is_dir($modulesDir)) {
				$mods = @scandir($modulesDir);
				if ($mods && is_array($mods)) {
					foreach ($mods as $m) {
						if (!is_dir($modulesDir . '/' . $m)) continue;
						$p = $modulesDir . '/' . $m . '/' . $cfgFile;
						if (!file_exists($p)) continue;
						$xml = @simplexml_load_file($p);
						if (!$xml) continue;
						$nodes = $xml->xpath('//action[@id = "' . $aid . '"]');
						if ($nodes && isset($nodes[0])) {
							$n = $nodes[0];
							$cfg = array(
								'module' => (string) $m,
								'controller' => (string) $n->attributes()->controller,
								'role' => (string) $n->attributes()->role,
								'log' => ((string) $n->attributes()->log) === 'true' ? 1 : 0,
							);
							$action[$aid] = json_encode($cfg);
							break;
						}
					}
				}
			}
		}
	}
	if(!isset($action[$id]))throw new Exception('Action not found: '.$id);
	return $action[$id];}
function getSkin(){
	if(val::$skin==NULL){
		$skinName=getConfig('skin');
		if(class_exists($skinName))val::$skin=new $skinName(val::$skin);
		else throw new Exception('Configured skin \''.$skinName.'\' does not exist. Check the system settings.');}
	return val::$skin;}
function getPageId(){return val::$pageId;}
function setPageId($pageId){val::$pageId=$pageId;}
function getTemplateEngine($i18n,ViewHandler $viewHandler=NULL){
	if(val::$templateEngine==NULL)val::$templateEngine=new TemplateEngine(WebSoccer::getInstance(),$i18n,$viewHandler);
	return val::$templateEngine;}
function getRequestParameter($name){
	if(isset($_REQUEST[$name])){
		$value=$_REQUEST[$name];
		if (is_array($value)) {
			$value=implode(',', array_filter(array_map('trim', array_map('strval', $value)), 'strlen'));
		} else {
			$value=trim($value);
		}
		if(strlen((string)$value)){return$value;}}
	return NULL;}
function getInternalUrl($pageId=NULL,$queryString='',$fullUrl=FALSE){
	if($pageId==NULL)$pageId=PageId();
	if(strlen((string)$queryString))$queryString='&'.$queryString;
	if($fullUrl){
		$url=getConfig('homepage').getConfig('context_root');
		if($pageId!='home'||strlen((string)$queryString))$url.='/?page='.$pageId.$queryString;}
	else$url=getConfig('context_root').'/?page='.$pageId.$queryString;
	return$url;}
function getInternalActionUrl($actionId,$queryString='',$pageId=NULL,$fullUrl=FALSE){
	if($pageId==NULL)$pageId=Request('page');
	if(strlen((string)$queryString)){$queryString='&'.$queryString;}
	$url=getConfig('context_root').'/?page='.$pageId.$queryString.'&action='.$actionId;
	if($fullUrl)$url=getConfig('homepage').$url;
	return$url;}
function getFormattedDate($timestamp=NULL){
	if($timestamp==NULL)$timestamp=getNowAsTimestamp();
	return date(getConfig('date_format'),$timestamp);}
function getFormattedDatetime($timestamp, ?I18n $i18n = NULL){
	if($timestamp==NULL)$timestamp=getNowAsTimestamp();
	if($i18n!=NULL){
		$dateWord=StringUtil::convertTimestampToWord($timestamp,getNowAsTimestamp(),$i18n);
		if(strlen((string)$dateWord))return$dateWord.','.date(getConfig('time_format'),$timestamp);}
	return date(getConfig('datetime_format'),$timestamp);}
function getNowAsTimestamp(){
	return time();}
function resetConfigCache(bool $waitForLock=true){
	getConfig('supported_languages');
	$cacheBuilder=new ConfigCacheFileWriter(getSupportedLanguages());
	return $cacheBuilder->buildConfigCache($waitForLock);}
function addFrontMessage(FrontMessage$message){
		val::$_frontMessages[]=$message;}
function getFrontMessages(){
	if(val::$_frontMessages==NULL)val::$_frontMessages=[];
	return val::$_frontMessages;}
function setAjaxRequest($isAjaxRequest){
	val::$_isAjaxRequest=$isAjaxRequest;}
function isAjaxRequest(){return val::$_isAjaxRequest;}
function getContextParameters(){
	if(val::$_contextParameters==NULL)val::$_contextParameters=[];
	return val::$_contextParameters;}
function addContextParameter($name,$value){
	if(val::$_contextParameters==NULL)val::$_contextParameters=[];
	val::$_contextParameters[$name]=$value;}
}
// gekapselte original WebSocccer Klasse
function WebSoccer_class(){
/**
 * Core functions and application context state of the current request.
 *
 * @author Ingo Hofman
 */
class WebSoccer{
	private static $_instance;
	private $_skin;
	private $_pageId;
	private $_templateEngine;
	private $_frontMessages;
	private $_isAjaxRequest;
	private $_user;
	private $_contextParameters;
	static function getInstance(){
        if(self::$_instance==NULL)self::$_instance=new WebSoccer();
        return self::$_instance;}
    function __construct(){
		$this->_isAjaxRequest=FALSE;}
    function getUser(){
    	if($this->_user==NULL)$this->_user=new User();
    	return$this->_user;}
	function getConfig($name,$default=null){
		global$conf;
        if (in_array($name,['projectname','project_shortname','players_aging'],true)) return getConfig($name,$default);
        if(!isset($conf[$name])){
			if($default!==null)return$default;
			throw new Exception('Missing configuration: '.$name);
		}
		return$conf[$name];}
	function getAction($id){
		global$action;
		if(!isset($action[$id])){
			// Fallback for stale/unwritable config cache: resolve from module.xml on demand.
			$aid = trim((string) $id);
			if (strlen($aid)) {
				$modulesDir = defined('FOLDER_MODULES') ? FOLDER_MODULES : (defined('BASE_FOLDER') ? (BASE_FOLDER . '/modules') : null);
				$cfgFile = defined('MODULE_CONFIG_FILENAME') ? MODULE_CONFIG_FILENAME : 'module.xml';
				if ($modulesDir && is_dir($modulesDir)) {
					$mods = @scandir($modulesDir);
					if ($mods && is_array($mods)) {
						foreach ($mods as $m) {
							if (!is_dir($modulesDir . '/' . $m)) continue;
							$p = $modulesDir . '/' . $m . '/' . $cfgFile;
							if (!file_exists($p)) continue;
							$xml = @simplexml_load_file($p);
							if (!$xml) continue;
							$nodes = $xml->xpath('//action[@id = "' . $aid . '"]');
							if ($nodes && isset($nodes[0])) {
								$n = $nodes[0];
								$cfg = array(
									'module' => (string) $m,
									'controller' => (string) $n->attributes()->controller,
									'role' => (string) $n->attributes()->role,
									'log' => ((string) $n->attributes()->log) === 'true' ? 1 : 0,
								);
								$action[$aid] = json_encode($cfg);
								break;
							}
						}
					}
				}
			}
		}
		if(!isset($action[$id]))throw new Exception('Action not found: '.$id);
		return$action[$id];}
	function getSkin(){
		if($this->_skin==NULL){
			$skinName=getConfig('skin');
			if(class_exists($skinName))$this->_skin=new $skinName($this);
			else throw new Exception('Configured skin \''.$skinName.'\' does not exist. Check the system settings.');}
		return$this->_skin;}
	function getPageId(){
		return$this->_pageId;}
	function setPageId($pageId){
		$this->_pageId=$pageId;}
	function getTemplateEngine($i18n,ViewHandler$viewHandler=NULL){
		if($this->_templateEngine==NULL)$this->_templateEngine=new TemplateEngine($this,$i18n,$viewHandler);
		return$this->_templateEngine;}
	function getRequestParameter($name){
		if (isset($_REQUEST[$name])){
			$value=$_REQUEST[$name];
			if (is_array($value)) {
				$value=implode(',', array_filter(array_map('trim', array_map('strval', $value)), 'strlen'));
			} else {
				$value=trim($value);
			}
			if(strlen($value))return$value;}
		return NULL;}
	function getInternalUrl($pageId=NULL,$queryString='',$fullUrl=FALSE){
		if($pageId==NULL)$pageId=$this->getPageId();
		if(strlen($queryString))$queryString='&'.$queryString;
		if($fullUrl){
			$url=getConfig('homepage').getConfig('context_root');
			if($pageId!='home'||strlen($queryString))$url .='/?page='.$pageId.$queryString;}
		else$url=getConfig('context_root').'/?page='.$pageId.$queryString;
		return$url;}
	function getInternalActionUrl($actionId,$queryString='',$pageId=NULL,$fullUrl=FALSE){
		if($pageId==NULL)$pageId=$this->getRequestParameter('page');
		if(strlen($queryString))$queryString='&'.$queryString;
		$url=getConfig('context_root').'/?page='.$pageId.$queryString.'&action='.$actionId;
		if($fullUrl)$url=getConfig('homepage').$url;
		return$url;}
	function getFormattedDate($timestamp=NULL){
		if($timestamp==NULL)$timestamp=$this->getNowAsTimestamp();
		return date(getConfig('date_format'),$timestamp);}
	function getFormattedDatetime($timestamp, ?I18n $i18n = NULL){
		if($timestamp==NULL)$timestamp=$this->getNowAsTimestamp();
		if($i18n!=NULL){
			$dateWord=StringUtil::convertTimestampToWord($timestamp,$this->getNowAsTimestamp(),$i18n);
			if(strlen($dateWord))return$dateWord.', '.date(getConfig('time_format'),$timestamp);}
		return date(getConfig('datetime_format'),$timestamp);}
	function getNowAsTimestamp(){
		return getNowAsTimestamp();}
	function resetConfigCache(){
		$i18n=I18n::getInstance(getConfig('supported_languages'));
		$cacheBuilder=new ConfigCacheFileWriter($i18n->getSupportedLanguages());
		$cacheBuilder->buildConfigCache();}
	function addFrontMessage(FrontMessage $message){
		$this->_frontMessages[]=$message;}
	function getFrontMessages(){
		if($this->_frontMessages==NULL)$this->_frontMessages=[];
		return$this->_frontMessages;}
	function setAjaxRequest($isAjaxRequest){
		$this->_isAjaxRequest=$isAjaxRequest;}
	function isAjaxRequest(){
		return$this->_isAjaxRequest;}
	function getContextParameters(){
		if($this->_contextParameters==NULL)$this->_contextParameters=[];
		return$this->_contextParameters;}
	function addContextParameter($name,$value){
		if($this->_contextParameters==NULL)$this->_contextParameters=[];
		$this->_contextParameters[$name]=$value;}}
/**
 * Data Base Connection class.
 * As native PHP functions.
 *
 * @author Rolf Joseph
 */
function DbConnection(){
function DbConnection_functions(){
function connect($host,$user,$password,$dbname){
	val::$connection=new mysqli($host,$user,$password,$dbname);
	val::$connection->set_charset('utf8mb4');
	if(mysqli_connect_error()){throw new Exception('Die Datenbank ist zur Zeit nicht verf�gbar: ('.mysqli_connect_errno().') '.mysqli_connect_error());}}
function close(){
	if (val::$connection instanceof mysqli) {
		try {
			val::$connection->close();
		} catch (Throwable $e) {
		}
	}
	val::$connection = null;
}
function querySelect($fromTable,$columns,$whereCondition,$parameters=NULL,$limit=NULL){
	$queryStr=buildQueryString($fromTable,$columns,$whereCondition,$parameters,$limit);
	return executeQuery($queryStr);}
function queryCachedSelect($fromTable,$columns,$whereCondition,$parameters = NULL,$limit = NULL){
	$queryStr=buildQueryString($fromTable,$columns,$whereCondition,$parameters,$limit);
	if(isset($queryCache[$queryStr]))return $queryCache[$queryStr];
	$result=executeQuery($queryStr);
	$rows=[];
	while($row=$result->fetch_array())$rows[]=$row;
	$result->free();
	$queryCache[$queryStr]=$rows;
	return$rows;}
function queryUpdate($fromTable,$columns,$whereCondition,$parameters){
	$queryStr='UPDATE '.$fromTable.' SET ';
	$queryStr=$queryStr.buildColumnsValueList($columns);
	$queryStr=$queryStr.' WHERE ';
	$wherePart=buildWherePart($whereCondition,$parameters);
	$queryStr=$queryStr.$wherePart;
	executeQuery($queryStr);
	$queryCache=[];}
function queryDelete($fromTable,$whereCondition,$parameters){
	$queryStr='DELETE FROM '.$fromTable;
	$queryStr=$queryStr.' WHERE ';
	$wherePart=buildWherePart($whereCondition,$parameters);
	$queryStr=$queryStr.$wherePart;
	executeQuery($queryStr);
	$queryCache=[];}
function queryInsert($fromTable,$columns){
	$queryStr='INSERT '.$fromTable.' SET ';
	$queryStr=$queryStr.buildColumnsValueList($columns);
	executeQuery($queryStr);}
function getLastInsertedId(){
	return val::$connection->insert_id;}
/**
 * Backtick-quote column/table identifiers so reserved words (e.g. RANK in MySQL 8+) work in SET clauses.
 * Splits alias.column into `alias`.`column` (UPDATE ... JOIN); single identifiers stay `name`.
 */
function quoteDbIdentifier($name) {
	$name = (string) $name;
	if (preg_match('/^[A-Za-z0-9_]+\\.[A-Za-z0-9_]+$/', $name)) {
		$parts = explode('.', $name, 2);
		return '`' . str_replace('`', '``', $parts[0]) . '`.`' . str_replace('`', '``', $parts[1]) . '`';
	}
	return '`' . str_replace('`', '``', $name) . '`';
}
function buildQueryString($fromTable,$columns,$whereCondition,$parameters=NULL,$limit=NULL)
{	$queryStr='SELECT ';
	if(is_array($columns)){
		$firstColumn=TRUE;
		foreach($columns as$dbName=>$aliasName){
			if(!$firstColumn)$queryStr=$queryStr.',';
			else$firstColumn=FALSE;
			if(is_numeric($dbName))$dbName=$aliasName;
			$queryStr=$queryStr.$dbName.' AS '.$aliasName;}}
	else$queryStr = $queryStr.$columns;
	$queryStr=$queryStr.' FROM '.$fromTable.' WHERE ';
	$wherePart=buildWherePart($whereCondition,$parameters);
	if(!empty($limit))$wherePart=$wherePart.' LIMIT '.$limit;
	$queryStr=$queryStr.$wherePart;
	return$queryStr;}
function buildColumnsValueList($columns){
	$queryStr='';
	$firstColumn=TRUE;
	foreach($columns as$dbName=>$value){
		if(!$firstColumn)$queryStr=$queryStr.',';
		else$firstColumn=FALSE;
		if(strlen((string)($value??'')))$columnValue = '\''.val::$connection->real_escape_string((string)$value).'\'';
		else$columnValue='DEFAULT';
		$queryStr=$queryStr.quoteDbIdentifier($dbName).'='.$columnValue;}
	return$queryStr;}
function buildWherePart($whereCondition,$parameters){
	if($parameters===NULL||(is_array($parameters)&&count($parameters)===0))return$whereCondition;
	$maskedParameters=prepareParameters($parameters);
	return interpolateSqlParameters($whereCondition,$maskedParameters);}
function interpolateSqlParameters($template,$parameters){
	$values=is_array($parameters)?array_values($parameters):array($parameters);
	$next=0;
	return preg_replace_callback('/%(?:(\d+)\$)?[sduf](?![A-Za-z0-9_])/',function($match)use($values,&$next){
		if(isset($match[1])&&$match[1]!=='')$index=max(0,(int)$match[1]-1);
		else$index=$next++;
		return array_key_exists($index,$values)?(string)$values[$index]:$match[0];
	},(string)$template);}
function prepareParameters($parameters){
	if(!is_array($parameters))$parameters=[$parameters];
	$arrayLength=count($parameters);
	for($i=0;$i<$arrayLength;++$i)$parameters[$i]=val::$connection->real_escape_string(trim((string)($parameters[$i]??'')));
	return$parameters;}
function executeQuery($queryStr){
	val::$lastSqlForDebug = $queryStr;
	$queryResult=val::$connection->query($queryStr);
	if (!$queryResult) {
		$err = val::$connection->error;
		if (class_exists('DbConnection', false)) {
			throw new Exception(DbConnection::buildDatabaseErrorMessageWithOptionalSqlDebug($err, (string) $queryStr));
		}
		throw new Exception('Database Query Error: ' . $err);
	}
	return$queryResult;}}
/**
 * Data Base Connection class.
 *
 * @author Ingo Hofmann
 */
function DbConnection_class(){
class DbConnection{
	public $connection;
	/** @var string Letzte ausgeführte SQL (bei Fehler für Diagnose, siehe <code>debug_sql_in_errors</code>). */
	public $lastQueryForDebug = '';
	private static $_instance;
	private $_queryCache;

	/**
	 * Fehlertext für DB-Exceptions; bei <code>$conf['debug_sql_in_errors']='1'</code> SQL anhängen und nach
	 * <code>generated/sql_error_last.log</code> schreiben (damit sichtbar bleibt, auch wenn die Fehlerseite nur eine Zeile zeigt).
	 * Bei „Unknown column“ wird dieselbe Log-Zeile zusätzlich ohne Debug-Flag geschrieben (SQL nicht im Klartext an Gäste),
	 * damit Schema-/Deploy-Widersprüche wie <code>m.pokalname</code> per SFTP klärbar sind.
	 *
	 * @param string $mysqliError
	 * @param string $queryStr
	 * @return string
	 */
	public static function buildDatabaseErrorMessageWithOptionalSqlDebug($mysqliError, $queryStr) {
		$mysqliError = (string) $mysqliError;
		$queryStr = (string) $queryStr;
		$msg = 'Database Query Error: ' . $mysqliError;
		$append = false;
		try {
			if (function_exists('getConfig')) {
				$append = (trim((string) getConfig('debug_sql_in_errors', '0')) === '1');
			}
		} catch (Throwable $e) {
			$append = false;
		}
		$unknownColumn = stripos($mysqliError, 'Unknown column') !== false;
		if ($queryStr === '' || (!$append && !$unknownColumn)) {
			return $msg;
		}
		$sql = $queryStr;
		if (strlen($sql) > 12000) {
			$sql = substr($sql, 0, 12000) . "\n...[SQL truncated]";
		}
		$dir = (defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . DIRECTORY_SEPARATOR . '..') . DIRECTORY_SEPARATOR . 'generated';
		$log = $dir . DIRECTORY_SEPARATOR . 'sql_error_last.log';
		$line = date('c') . ' ' . $mysqliError . "\n\n" . $sql . "\n\n----------\n\n";
		if (class_exists('LogFileUtil', true)) {
			LogFileUtil::append($log, $line);
		} else {
			@file_put_contents($log, $line, FILE_APPEND | LOCK_EX);
		}
		$msg .= "\n\n(Hinweis: SQL auch in generated/sql_error_last.log auf dem Server.)";
		if ($append) {
			$msg .= "\n\n[debug_sql_in_errors=1] SQL:\n" . $sql;
		}
		return $msg;
	}

	static function getInstance(){
		if(self::$_instance==NULL)self::$_instance=new DbConnection();
		return self::$_instance;}
	function connect($host,$user,$password,$dbname){
		if ($this->connection instanceof mysqli) {
			try {
				$this->connection->close();
			} catch (Throwable $e) {
			}
		}
		$this->connection = null;
		@$this->connection=new mysqli($host,$user,$password,$dbname);
		@$this->connection->set_charset('utf8mb4');
		if(mysqli_connect_error())throw new Exception('Database Connection Error ('.mysqli_connect_errno().') '.mysqli_connect_error());
	}
	function close(){
		if ($this->connection instanceof mysqli) {
			try {
				$this->connection->close();
			} catch (Throwable $e) {
			}
		}
		$this->connection = null;}
	function querySelect($columns,$fromTable,$whereCondition,$parameters=NULL,$limit=NULL){
		$queryStr=$this->buildQueryString($columns,$fromTable,$whereCondition,$parameters,$limit);
		return $this->executeQuery($queryStr);}
	function queryCachedSelect($columns,$fromTable,$whereCondition,$parameters=NULL,$limit=NULL){
		$queryStr=$this->buildQueryString($columns,$fromTable,$whereCondition,$parameters,$limit);
		if(isset($this->_queryCache[$queryStr]))return$this->_queryCache[$queryStr];
		$result=$this->executeQuery($queryStr);
		$rows=[];
		while($row=$result->fetch_array())$rows[]=$row;
		$result->free();
		$this->_queryCache[$queryStr]=$rows;
		return$rows;}
	function queryRows($queryStr){
		$result=$this->executeQuery($queryStr);
		$rows=[];
		if($result instanceof mysqli_result){
			while($row=$result->fetch_array())$rows[]=$row;
			$result->free();
		}
		return $rows;}
	function queryUpdate($columns,$fromTable,$whereCondition,$parameters){
		$queryStr='UPDATE '.$fromTable.' SET ';
		$queryStr=$queryStr.self::buildColumnsValueList($columns);
		$queryStr=$queryStr.' WHERE ';
		$wherePart=self::buildWherePart($whereCondition, $parameters);
		$queryStr=$queryStr.$wherePart;
        $protectionClubs=[];
        $protectionTable=strtolower(trim($fromTable,' `'));
        $contractChange=($protectionTable==='verein' && array_intersect(['user_id','user_id_actual','liga_id','parent_club_id'],array_keys($columns)))
            || ($protectionTable==='liga' && array_key_exists('visibility_mode',$columns));
        if ($contractChange && class_exists('ClubProtectionService') && ClubProtectionService::ready($this)) {
            $at=(int)getNowAsTimestamp();
            $source='SELECT id FROM '.$fromTable.' WHERE '.$wherePart;
            if ($protectionTable==='liga') $source="SELECT id FROM verein WHERE nationalteam='0' AND liga_id IN ($source)";
            $protectionClubs=array_unique(array_map('intval',array_column($this->queryRows($source),'id')));
            foreach ($protectionClubs as $club) ClubProtectionService::reconcile($this,$club,$at);
        }
		$this->executeQuery($queryStr);
        foreach ($protectionClubs as $club) ClubProtectionService::reconcile($this,$club,$at);
		$this->_queryCache=[];}
	function queryDelete($fromTable,$whereCondition,$parameters){
		$queryStr='DELETE FROM '.$fromTable;
		$queryStr=$queryStr.' WHERE ';
		$wherePart=self::buildWherePart($whereCondition,$parameters);
		$queryStr=$queryStr.$wherePart;
		$this->executeQuery($queryStr);
		$this->_queryCache=[];}
	function queryInsert($columns,$fromTable,$quoteEmptyStringColumns=array()){
		$queryStr='INSERT '.$fromTable.' SET ';
		$queryStr=$queryStr.$this->buildColumnsValueList($columns,$quoteEmptyStringColumns);
		$this->executeQuery($queryStr);}
	function getLastInsertedId(){
		return$this->connection->insert_id;}
	private function buildQueryString($columns,$fromTable,$whereCondition,$parameters=NULL,$limit=NULL){
		$queryStr='SELECT ';
		if (is_array($columns)){
			$firstColumn=TRUE;
			foreach($columns as$dbName=>$aliasName){
				if(!$firstColumn)$queryStr=$queryStr.', ';
				else$firstColumn=FALSE;
				if(is_numeric($dbName))$dbName=$aliasName;
				$queryStr=$queryStr.$dbName.' AS '.$aliasName;}}
		else$queryStr=$queryStr.$columns;
		$queryStr=$queryStr.' FROM '.$fromTable.' WHERE ';
		$wherePart=self::buildWherePart($whereCondition,$parameters);
		if(!empty($limit))$wherePart=$wherePart.' LIMIT '.$limit;
		$queryStr=$queryStr.$wherePart;
		return$queryStr;}
	private function quoteDbIdentifier($name) {
		$name = (string) $name;
		if (preg_match('/^[A-Za-z0-9_]+\\.[A-Za-z0-9_]+$/', $name)) {
			$parts = explode('.', $name, 2);
			return '`' . str_replace('`', '``', $parts[0]) . '`.`' . str_replace('`', '``', $parts[1]) . '`';
		}
		return '`' . str_replace('`', '``', $name) . '`';
	}
	private function buildColumnsValueList($columns,$quoteEmptyStringColumns=array()){
		$queryStr='';
		$firstColumn=TRUE;
		foreach($columns as$dbName=>$value){
			if(!$firstColumn)$queryStr=$queryStr.', ';
			else$firstColumn=FALSE;
			$strVal=(string)($value??'');
			$quoteEmpty=in_array($dbName,$quoteEmptyStringColumns,true);
			if(strlen($strVal)||$quoteEmpty)$columnValue='\''.$this->connection->real_escape_string($strVal).'\'';
			else$columnValue='DEFAULT';
			$queryStr=$queryStr.$this->quoteDbIdentifier($dbName).'='.$columnValue;}
		return$queryStr;}
	private function buildWherePart($whereCondition,$parameters){
		if($parameters===NULL||(is_array($parameters)&&count($parameters)===0))return$whereCondition;
		$maskedParameters=self::prepareParameters($parameters);
		return self::interpolateSqlParameters($whereCondition,$maskedParameters);}
	private static function interpolateSqlParameters($template,$parameters){
		$values=is_array($parameters)?array_values($parameters):array($parameters);
		$next=0;
		return preg_replace_callback('/%(?:(\d+)\$)?[sduf](?![A-Za-z0-9_])/',function($match)use($values,&$next){
			if(isset($match[1])&&$match[1]!=='')$index=max(0,(int)$match[1]-1);
			else$index=$next++;
			return array_key_exists($index,$values)?(string)$values[$index]:$match[0];
		},(string)$template);}
	function prepareParameters($parameters){
		if(!is_array($parameters))$parameters=[$parameters];
		$arrayLength=count($parameters);
		for($i=0;$i<$arrayLength;$i++)$parameters[$i]=$this->connection->real_escape_string(trim((string)($parameters[$i]??'')));
		return$parameters;}
	function executeQuery($queryStr){
		$this->lastQueryForDebug = (string) $queryStr;
		$t0 = null;
		if (class_exists('RequestProfiler', false) && RequestProfiler::isActive()) {
			$t0 = microtime(true);
		}
		$queryResult = false;
		try {
			$queryResult = $this->connection->query($queryStr);
		} catch (Throwable $e) {
			// mysqli strict mode (MYSQLI_REPORT_ERROR): query() throws instead of returning false.
			$err = '';
			if ($this->connection instanceof mysqli) {
				$err = (string) $this->connection->error;
			}
			if ($err === '') {
				$err = $e->getMessage();
			}
			throw new Exception(self::buildDatabaseErrorMessageWithOptionalSqlDebug($err, (string) $queryStr));
		}
		if ($t0 !== null && class_exists('RequestProfiler', false)) {
			RequestProfiler::recordQuery($queryStr, microtime(true) - $t0);
		}
		if(!$queryResult) {
			$err = $this->connection->error;
			throw new Exception(self::buildDatabaseErrorMessageWithOptionalSqlDebug($err, (string) $queryStr));
		}
		return$queryResult;}}
function I18n(){
define('PAGE_NAV_LABEL_SUFFIX','_navlabel');
define('LANG_SESSION_PARAM','lang');
/**
 * Use the native PHP function instead the instance I18n.
 *
 * @author Rolf Joseph
 */
/**
 * Handles internationalization tasks,
 * as native PHP functions.
 *
 * @author Rolf Joseph
 */
function I18n_functions(){
function getSupportedLanguages(){
	global $supportedLanguages;
	$raw = trim((string) getConfig('supported_languages'));
	$langs = array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
	if (!count($langs)) {
		$langs = array('de');
	}
	$supportedLanguages = $langs;
	return $supportedLanguages;}
function getCurrentLanguage(){
	global $currentLanguage, $supportedLanguages;
	if($currentLanguage==0){
		if(!is_array($supportedLanguages) || !count($supportedLanguages)){
			$supportedLanguages = getSupportedLanguages();
		}
		if(isset($_SESSION[LANG_SESSION_PARAM]))$lang=$_SESSION[LANG_SESSION_PARAM];
		elseif(isset($_SERVER['HTTP_ACCEPT_LANGUAGE']))$lang=strtolower(substr($_SERVER['HTTP_ACCEPT_LANGUAGE'],0,2));
		else$lang=$supportedLanguages[0];
		if(!in_array($lang,$supportedLanguages,true))$lang=$supportedLanguages[0];
		$currentLanguage=$lang;}
	return $currentLanguage;}
function setCurrentLanguage($language){
	global $currentLanguage, $supportedLanguages;
	if($language==$currentLanguage)return;
	$lang=strtolower($language);
	if(!is_array($supportedLanguages) || !count($supportedLanguages)){
		$supportedLanguages = array('de');
	}
	if(!in_array($lang,$supportedLanguages))$lang=getCurrentLanguage();
	$_SESSION['lang']=$lang;
	$currentLanguage=$lang;}
function getMessage($messageKey,$paramaters=null){
	global $msg;
	if(!hasMessage($messageKey)){
		$fallbacks=array(
			'nav_datacenter_navlabel'=>array('de'=>'Datencenter','en'=>'Data Center'),
			'datacenter_navlabel'=>array('de'=>'Datencenter','en'=>'Data Center'),
			'datacenter_title'=>array('de'=>'Datencenter','en'=>'Data Center'),
			'datacenter_subtitle'=>array('de'=>'Zahlen. Rekorde. Legenden.','en'=>'Numbers. Records. Legends.')
		);
		$lang=getCurrentLanguage();
		if(isset($fallbacks[$messageKey]))return $fallbacks[$messageKey][isset($fallbacks[$messageKey][$lang])?$lang:'de'];
		return '???'.$messageKey.'???';}
	$message=stripslashes($msg[$messageKey]);
	if($paramaters!==null&&$paramaters!==''){
		try{
			if(is_array($paramaters)){$message=vsprintf($message,$paramaters);}
			else{$message=sprintf($message,$paramaters);}
		}catch(ValueError $e){}
	}
	return $message;}
function hasMessage($messageKey){
	global $msg;
	return isset($msg[$messageKey]);}
function getNavigationLabel($pageId){
	$key = $pageId.'_navlabel';
	if (hasMessage($key)) {
		return Message($key);
	}
	$normalizedKey = str_replace('-', '_', $pageId).'_navlabel';
	if ($normalizedKey !== $key && hasMessage($normalizedKey)) {
		return Message($normalizedKey);
	}
	return Message($key);}}
/**
 * Handles internationalization tasks.
 *
 * @author Ingo Hofmann
 */
function I18n_class(){
class I18n{
	private static $_instance;
	private $_currentLanguage;
	private $_supportedLanguages;
	static function getInstance($supportedLanguages){
		if(self::$_instance==NULL)self::$_instance=new I18n($supportedLanguages);
		return self::$_instance;}
	function getCurrentLanguage(){
		if($this->_currentLanguage==NULL){
			if (!is_array($this->_supportedLanguages) || !count($this->_supportedLanguages)) {
				$this->_supportedLanguages = array('de');
			}
			if (isset($_SESSION[LANG_SESSION_PARAM]))$lang=$_SESSION[LANG_SESSION_PARAM];
			elseif(isset($_SERVER['HTTP_ACCEPT_LANGUAGE']))$lang=strtolower(substr($_SERVER['HTTP_ACCEPT_LANGUAGE'],0,2));
			else$lang=$this->_supportedLanguages[0];
			if(!in_array($lang,$this->_supportedLanguages))$lang=$this->_supportedLanguages[0];
			$this->_currentLanguage=$lang;}
		return$this->_currentLanguage;}
	function setCurrentLanguage($language){
		if($language==$this->_currentLanguage)return;
		if (!is_array($this->_supportedLanguages) || !count($this->_supportedLanguages)) {
			$this->_supportedLanguages = array('de');
		}
		$lang=strtolower($language);
		if(!in_array($lang,$this->_supportedLanguages,true))$lang=$this->getCurrentLanguage();
		$_SESSION[LANG_SESSION_PARAM]=$lang;
		$this->_currentLanguage=$lang;}
	function getMessage($messageKey,$paramaters=NULL){
		global$msg;
		if(!$this->hasMessage($messageKey)){
			$fallbacks=array(
				'nav_datacenter_navlabel'=>array('de'=>'Datencenter','en'=>'Data Center'),
				'datacenter_navlabel'=>array('de'=>'Datencenter','en'=>'Data Center'),
				'datacenter_title'=>array('de'=>'Datencenter','en'=>'Data Center'),
				'datacenter_subtitle'=>array('de'=>'Zahlen. Rekorde. Legenden.','en'=>'Numbers. Records. Legends.')
			);
			$lang=$this->getCurrentLanguage();
			if(isset($fallbacks[$messageKey]))return$fallbacks[$messageKey][isset($fallbacks[$messageKey][$lang])?$lang:'de'];
			return'???'.$messageKey.'???';}
		$message=stripslashes($msg[$messageKey]);
		if($paramaters!==NULL&&$paramaters!==''){
			try{
				if(is_array($paramaters)){$message=vsprintf($message,$paramaters);}
				else{$message=sprintf($message,$paramaters);}
			}catch(ValueError $e){}
		}
		return$message;}
	function hasMessage($messageKey){
		global$msg;
		return isset($msg[$messageKey]);}
	function getNavigationLabel($pageId){
		return$this->getMessage($pageId.PAGE_NAV_LABEL_SUFFIX);}
	function getSupportedLanguages(){
		return$this->_supportedLanguages;}
	private function __construct($supportedLanguages){
		$raw = is_string($supportedLanguages) ? $supportedLanguages : '';
		$langs = array_values(array_filter(array_map('trim', explode(',', $raw)), 'strlen'));
		if (!count($langs)) {
			$langs = array('de');
		}
		$this->_supportedLanguages = $langs;
	}}
}}}}}}}
