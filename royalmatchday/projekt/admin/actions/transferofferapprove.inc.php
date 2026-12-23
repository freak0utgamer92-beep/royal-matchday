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
$expected = $_SESSION['rmd_transfer_approval_token'] ?? '';
$submitted = $_POST['approval_token'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $expected === '' || !is_string($submitted) || !hash_equals($expected, $submitted)
		|| !empty($admin['r_demo']) || (empty($admin['r_daten']) && empty($admin['r_admin']))) {
	echo createErrorMessage(getMessage('subpage_error_alertbox_title'), getMessage('error_access_denied'), true);
	return;
}
try {
	$executed = TransferNegotiationService::decideAdminApproval($website, $db, (int) ($_POST['id'] ?? 0),
		(int) ($admin['id'] ?? 0), 'approve');
	if (!$executed) {
		throw new RuntimeException(getMessage('transfermarket_err_sportcourt_transfer_blocked'));
	}
	echo createSuccessMessage(getMessage('transferoffer_approval_success'), '');
} catch (Throwable $e) {
	echo createErrorMessage(getMessage('subpage_error_alertbox_title'), htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'), true);
}
