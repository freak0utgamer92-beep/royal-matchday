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
define('BASE_FOLDER', __DIR__ .'/..');
if (!defined('OWSPRO_ADMIN_SESSION')) {
	define('OWSPRO_ADMIN_SESSION', true);
}
include(BASE_FOLDER . '/admin/config/global.inc.php');
include(BASE_FOLDER . '/admin/functions.inc.php');

$configCache = ConfigCacheRuntimeLoader::load(CONFIGCACHE_FILE_ADMIN, array('adminpage'));
$adminpage = $configCache['adminpage'];

// include messages
$i18n = I18n::getInstance(getConfig('supported_languages'));

if (isset($_GET['lang'])) {
	$i18n->setCurrentLanguage($_GET['lang']);
}

$messageCache = ConfigCacheRuntimeLoader::load(
	sprintf(CONFIGCACHE_ADMINMESSAGES, $i18n->getCurrentLanguage()),
	array('msg'),
	array('msg' => isset($msg) && is_array($msg) ? $msg : array())
);
$msg = $messageCache['msg'];

$errors = array();
$inputUser = (isset($_POST['inputUser'])) ? $_POST['inputUser'] : FALSE;
$inputPassword = (isset($_POST['inputPassword'])) ? $_POST['inputPassword'] : FALSE;
$forwarded = (isset($_GET['forwarded']) && $_GET['forwarded'] == 1) ? TRUE : FALSE;
$loggedout = (isset($_GET['loggedout']) && $_GET['loggedout'] == 1) ? TRUE : FALSE;
$newpwd = (isset($_GET['newpwd']) && $_GET['newpwd'] == 1) ? TRUE : FALSE;

// process form
if ($inputUser or $inputPassword) {
	if (!$inputUser) {
		$errors['inputUser'] = getMessage('login_error_nousername');
	}
	if (!$inputPassword) {
		$errors['inputPassword'] = getMessage('login_error_nopassword');
	}

	if (count($errors) == 0) {

		// correct Pwd?
		$columns = array('id', 'passwort', 'passwort_salt', 'passwort_neu', 'name');
		$fromTable = 'admin';
		$whereCondition = 'name = \'%s\'';
		$parameters = $inputUser;
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);


		if($result->num_rows < 1) {
			$errors['inputUser'] = getMessage('login_error_unknownusername');
		} else {
			$admin = $result->fetch_array();

			$currentSalt = (string) $admin['passwort_salt'];
			$hashedPw = SecurityUtil::hashPassword($inputPassword, $currentSalt);
			$matchesCurrent = ($admin['passwort'] == $hashedPw);
			$matchesGenerated = ($admin['passwort_neu'] == $hashedPw);
			$legacyRecovery = false;
			if (!$matchesCurrent && !$matchesGenerated && strlen($currentSalt)) {
				$legacyHashedPw = SecurityUtil::hashPassword($inputPassword, '');
				$matchesCurrent = ($admin['passwort'] == $legacyHashedPw);
				$matchesGenerated = ($admin['passwort_neu'] == $legacyHashedPw);
				$legacyRecovery = ($matchesCurrent || $matchesGenerated);
			}
			if ($matchesCurrent || $matchesGenerated) {
				$finalHash = ($legacyRecovery) ? SecurityUtil::hashPassword($inputPassword, $currentSalt) : $hashedPw;
				$updateColumns = array();
				if (!strlen($currentSalt)) {
					$newSalt = SecurityUtil::generatePasswordSalt();
					$finalHash = SecurityUtil::hashPassword($inputPassword, $newSalt);
					$updateColumns['passwort_salt'] = $newSalt;
					if ($matchesCurrent) {
						$updateColumns['passwort'] = $finalHash;
					}
					if ($matchesGenerated) {
						$updateColumns['passwort_neu'] = $finalHash;
					}
				} elseif ($legacyRecovery) {
					if ($matchesCurrent) {
						$updateColumns['passwort'] = $finalHash;
					}
					if ($matchesGenerated) {
						$updateColumns['passwort_neu'] = $finalHash;
					}
				}
				// Neue Admin-Session: regenerate_id(true) statt destroy()+start() — zuverlässiger mit DB-Session-Handler (kein „leerer“ Zwischenzustand).
				$_SESSION = array();
				if (function_exists('session_regenerate_id')) {
					@session_regenerate_id(true);
				}
				$_SESSION['valid'] = 1;
				$_SESSION['userid'] = $admin['id'];
				try {
					RmdIngameAdmin::linkOnAdminLogin($db, (int) $admin['id'], $inputPassword);
				} catch (Throwable $linkError) {
					error_log('Ingame-Admin-Verknüpfung fehlgeschlagen: '.$linkError->getMessage());
				}

				// update new PW
				if ($matchesGenerated) {
					$updateColumns['passwort'] = $finalHash;
					$updateColumns['passwort_neu_angefordert'] = 0;
					$updateColumns['passwort_neu'] = '';
				}
				if (count($updateColumns) > 0) {
					$fromTable = 'admin';
					$whereCondition = 'id = %d';
					$parameter = $admin['id'];
					$db->queryUpdate($updateColumns, $fromTable, $whereCondition, $parameter);
				}

				// Session in DB sofort persistieren, bevor Location-Redirect (sonst leere Session beim nächsten Request).
				if (function_exists('session_write_close')) {
					session_write_close();
				}

				// write log
				  if ($admin['name']) {

					$ip = getenv('REMOTE_ADDR');
					$content = $admin['name'] .', '. $ip .', '. date('d.m.y - H:i:s');
					$content .= "\n";

					$datei = '../generated/adminlog.php';
					$fp = fopen($datei, 'a+');

					if (filesize($datei)) {
						$inhalt = fread($fp, filesize($datei));
					} else {
						$inhalt = '';
					}

					$inhalt .= $content;
					fwrite($fp, $content);
					fclose($fp);

				  }

				header('Cache-Control: no-store, no-cache, must-revalidate');
				header('Pragma: no-cache');
				// Absoluter Redirect zum Admin-Index **relativ zu diesem Script** (nicht context_root: das ist die Frontend-URL und kann /admin/admin/… erzeugen).
				$sn = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '/admin/login.php';
				$adminDir = rtrim(str_replace('\\', '/', dirname($sn)), '/');
				$path = ($adminDir === '' ? '/admin' : $adminDir) . '/index.php';
				$host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';
				$scheme = CookieHelper::isHttpsConnection() ? 'https' : 'http';
				if (strlen($host)) {
					header('Location: ' . $scheme . '://' . $host . $path);
				} else {
					header('location: index.php');
				}
				die();
			} else {
				$errors['inputPassword'] = getMessage('login_error_invalidpassword');
				// Kurze Verzögerung (kein sleep(5): löst bei manchen Hosts/WAFs „Missbrauch“-Muster aus, z. B. lima-city 403).
				sleep(1);
			}

		}
		$result->free();

	}
}

header('Content-type: text/html; charset=utf-8');
$loginBrand=htmlspecialchars((string)getConfig('projectname'),ENT_QUOTES,'UTF-8');
$loginLogo='../img/royal-matchday-logo.png';
?>
<!DOCTYPE html>
<html lang='de'>
  <head>
    <title><?=$loginBrand?> · AdminCenter 4.0</title>
    <link href='bootstrap/css/bootstrap.min.css' rel='stylesheet' media='screen'>
    <link rel='shortcut icon' type='image/x-icon' href="<?=htmlspecialchars((string)(getConfig('project_favicon','')?:'../favicon.ico'),ENT_QUOTES,'UTF-8')?>" />
    <meta charset='UTF-8'>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
      body { min-height: 100vh; padding: clamp(20px,9vh,100px) 12px 30px; background: linear-gradient(135deg,#0b1730,#172b4d); color: #17233a; }
      .rmd-login { max-width: 420px; padding: 24px; background: #fff; border: 1px solid #cad9eb; border-radius: 14px; box-shadow: 0 16px 32px #0004; }
      .rmd-login-brand { display: flex; gap: 10px; align-items: center; font-size: 19px; font-weight: 700; }
      .rmd-login-brand img { width: 86px; max-width: 32%; height: 38px; object-fit: contain; }
      .rmd-login h1 { font-size: 24px; margin: 8px 0 14px; }
      .rmd-login .control-group { margin-bottom: 12px; }
      .rmd-login input { width: 100%; min-height: 38px; border: 1px solid #8ca2bf; border-radius: 6px; padding: 7px 9px; }
      .rmd-login button { color: #fff; background: #c8102e; }
      .rmd-login button:hover { color: #fff; background: #a70d28; }
      .rmd-login a { color: #194d99; }
      .rmd-login :focus-visible { outline: 2px solid #2869d8; outline-offset: 2px; }
    </style>
  </head>
  <body>

	<main class='container rmd-login'>
   <div class="rmd-login-brand"><img src="<?=htmlspecialchars($loginLogo,ENT_QUOTES,'UTF-8')?>" alt=""><span><?=$loginBrand?> · AdminCenter 4.0</span></div>

		<h1><?php echo getMessage('login_title');?></h1>

<?php
if ($forwarded) {
	echo createWarningMessage(getMessage('login_alert_accessdenied_title'),getMessage('login_alert_accessdenied_content'));
} else if ($loggedout) {
	echo createSuccessMessage(getMessage('login_alert_logoutsuccess_title'),getMessage('login_alert_logoutsuccess_content'));
} else if ($newpwd) {
	echo createSuccessMessage(getMessage('login_alert_sentpassword_title'),getMessage('login_alert_sentpassword_content'));
} else if (count($errors) > 0) {
	echo createErrorMessage(getMessage('login_alert_error_title'),getMessage('login_alert_error_content'));
}
?>

		<p><a href='?lang=en'>English</a> | <a href='?lang=de'>Deutsch</a></p>

		<form action='login.php' method='post' class='form-horizontal'>
		  <div class='control-group<?php if (isset($errors['inputUser'])) echo ' error'; ?>'>
			<label class='control-label' for='inputUser'><?php echo getMessage('login_label_user');?></label>
			<div class='controls'>
			  <input type='text' name='inputUser' id='inputUser' placeholder='<?php echo getMessage('login_label_user');?>' required autocomplete='username' autocapitalize='off' autocorrect='off'>
			</div>
		  </div>
		  <div class='control-group<?php if (isset($errors['inputPassword'])) echo ' error'; ?>'>
			<label class='control-label' for='inputPassword'><?php echo getMessage('login_label_password');?></label>
			<div class='controls'>
			  <input type='password' name='inputPassword' id='inputPassword' placeholder='<?php echo getMessage('login_label_password');?>' required autocomplete='current-password'>
			</div>
		  </div>
		  <div class='control-group'>
			<div class='controls'>
			  <button type='submit' class='btn'><?php echo getMessage('login_button_logon');?></button>
			</div>
		  </div>
		</form>

		<p><a href='forgot-password.php'><?php echo getMessage('login_link_forgotpassword');?></a></p>

      <hr>

      <footer>
        <p>Powered by <a href='http://www.websoccer-sim.com' target='_blank'>OpenWebSoccer-Sim</a></p>
      </footer>
	</main>


    <script src='https://code.jquery.com/jquery-latest.min.js'></script>
    <script src='bootstrap/js/bootstrap.min.js'></script>
  </body>
</html>
