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
define('BASE_FOLDER', '../');
if (!defined('OWSPRO_ADMIN_SESSION')) {
	define('OWSPRO_ADMIN_SESSION', true);
}
require_once('config/global.inc.php');
require_once('functions.inc.php');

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
$inputEmail = (isset($_POST['inputEmail'])) ? trim($_POST['inputEmail']) : FALSE;

// process form
if ($inputEmail) {

	$now = getNowAsTimestamp();

	if (count($errors) == 0) {

		// correct Pwd?
		$columns = array('id', 'passwort_neu_angefordert', 'name', 'passwort_salt');
		$fromTable = 'admin';
		$whereCondition = 'email = \'%s\'';
		$parameters = $inputEmail;
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		$admin = $result->fetch_array();

		if($result->num_rows < 1) {
			$errors['inputEmail'] = getMessage('sendpassword_admin_usernotfound');
		} elseif ($admin['passwort_neu_angefordert'] > ($now-120*60)) {
			$errors['inputEmail'] = getMessage('sendpassword_admin_alreadysent');
		} else {
			$newPassword = SecurityUtil::generatePassword();
			$hashedPw = SecurityUtil::hashPassword($newPassword, $admin['passwort_salt']);

            try {
            	_sendEmail($inputEmail, $newPassword, $website, $i18n);
            } catch(Exception $e) {
            	$errors['inputEmail'] = $e->getMessage();
            }

			if (!isset($errors['inputEmail']) || $errors['inputEmail'] === '') {
				$columns = array('passwort_neu' => $hashedPw,
								'passwort_neu_angefordert' => $now);
				$fromTable = 'admin';
				$whereCondition = 'id = %d';
				$parameter = $admin['id'];
				$db->queryUpdate($columns, $fromTable, $whereCondition, $parameter);

				header('location: login.php?newpwd=1');
				die();
			}

		}
		$result->free();

	}
}

function _sendEmail($email, $password, $website, $i18n) {
	$tplparameters['newpassword'] = $password;

	EmailHelper::sendSystemEmailFromTemplate($website, $i18n,
		$email,
		getMessage('sendpassword_admin_email_subject'),
		'sendpassword_admin',
		$tplparameters);
}
?>
<!DOCTYPE html>
<html>
  <head>
    <title>AdminCenter - <?php echo getMessage('sendpassword_admin_title'); ?></title>
    <link href='bootstrap/css/bootstrap.min.css' rel='stylesheet' media='screen'>
    <meta charset='UTF-8'>
    <link rel='shortcut icon' type='image/x-icon' href='../favicon.ico' />
    <style type='text/css'>
      body {
        padding-top: 100px;
        padding-bottom: 40px;
      }
    </style>
  </head>
  <body>

	<div class='container'>

		<h1><?php echo getMessage('sendpassword_admin_title'); ?></h1>

<?php
if (count($errors) > 0) {
	foreach($errors as $key => $message) {
		echo createErrorMessage(getMessage('subpage_error_title'), $message, true);
	}

}
?>
		<p><?php echo getMessage('sendpassword_admin_intro'); ?></p>
		<form action='forgot-password.php' method='post' class='form-horizontal'>
		  <div class='control-group<?php if (isset($errors['inputEmail'])) echo ' error'; ?>'>
			<label class='control-label' for='inputEmail'><?php echo getMessage('sendpassword_admin_label_email'); ?></label>
			<div class='controls'>
			  <input type='email' name='inputEmail' id='inputEmail' placeholder='E-Mail' value='<?php echo escapeOutput($inputEmail); ?>'>
			</div>
		  </div>
		  <div class='control-group'>
			<div class='controls'>
			  <button type='submit' class='btn'><?php echo getMessage('sendpassword_admin_button'); ?></button>
			</div>
		  </div>
		</form>

		<p><a href='login.php'><?php echo getMessage('sendpassword_admin_loginlink'); ?></a>

      <hr>

      <footer>
        <p>Powered by <a href='http://www.websoccer-sim.com' target='_blank'>OpenWebSoccer-Sim</a></p>
      </footer>
	</div>


    <script src='https://code.jquery.com/jquery-latest.min.js'></script>
    <script src='bootstrap/js/bootstrap.min.js'></script>
  </body>
</html>
