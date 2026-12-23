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

/**
 * Helps sending e-mails.
 *
 * @author Ingo Hofmann
 */
class EmailHelper {

	/**
	 * Sends an e-mail (text format) from the system to the specified recipient.
	 * Difference to sendSystemEmail(): Content is extracted from a template file.
	 *
	 * @param WebSoccer $websoccer current context.
	 * @param I18n $i18n messages context
	 * @param string $recipient recipient e-mail address
	 * @param string $subject Already translated e-mail subject.
	 * @param string $templateName name of template (NOT template file name, i.e. WITHOUT file extension!) to use for the e-mail body.
	 * @param array $parameters array of parameters to use in the template (key=parameter name, value= parameter value).
	 */
	public static function sendSystemEmailFromTemplate(WebSoccer $websoccer, I18n $i18n, $recipient, $subject, $templateName, $parameters) {

		$emailTemplateEngine = new TemplateEngine($websoccer, $i18n, null);
		$template = $emailTemplateEngine->loadTemplate('emails/' . $templateName);
		$content = $template->render($parameters);

		self::sendSystemEmail($websoccer, $recipient, $subject, $content);
	}

	/**
	 * Sends an e-mail (text format) from the system to the specified recipient.
	 *
	 * @param WebSoccer $websoccer current context.
	 * @param I18n $i18n messages context
	 * @param string $recipient recipient e-mail address
	 * @param string $subject Already translated e-mail subject.
	 * @param string $content message content.
	 */
	public static function sendSystemEmail(WebSoccer $websoccer, $recipient, $subject, $content) {
		if (RmdTestSeasonRun::suppressExternalDelivery()) {
			return;
		}

		$recipient = trim((string) $recipient);
		if (!self::isValidEmail($recipient)) {
			throw new Exception('Invalid recipient e-mail address.');
		}

		$fromName = trim((string) getConfig('projectname'));
		$fromEmail = trim((string) getConfig('systememail'));
		if (!self::isValidEmail($fromEmail)) {
			$host = isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', (string) $_SERVER['HTTP_HOST']) : '';
			if (!strlen($host)) {
				$host = isset($_SERVER['SERVER_NAME']) ? (string) $_SERVER['SERVER_NAME'] : 'localhost';
			}
			$host = preg_replace('/[^a-zA-Z0-9\.\-]/', '', $host);
			if (!strlen($host)) {
				$host = 'localhost';
			}
			$fromEmail = 'noreply@' . $host;
		}
		if (!strlen($fromName)) {
			$fromName = 'WebSoccer';
		}
		$encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';

		$headers   = array();
		$headers[] = 'MIME-Version: 1.0';
		$headers[] = 'Content-Type: text/plain; charset=UTF-8';
		$headers[] = 'From: ' . $encodedFromName . ' <' . $fromEmail . '>';
		$headers[] = 'Reply-To: ' . $fromEmail;
		$headers[] = 'X-Mailer: OpenWebSoccer';

		$encodedsubject = '=?UTF-8?B?'.base64_encode($subject).'?=';

		if (@mail($recipient, $encodedsubject, $content, implode("\r\n", $headers)) == FALSE) {
			throw new Exception('e-mail not sent.');
		}
	}

	private static function isValidEmail($email) {
		$email = trim((string) $email);
		if (!strlen($email)) {
			return false;
		}
		return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
	}

}
?>
