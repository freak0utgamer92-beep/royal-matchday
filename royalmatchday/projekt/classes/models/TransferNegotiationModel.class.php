<?php
require_once __DIR__ . '/../services/TransferSigningDataService.class.php';
class TransferNegotiationModel implements IModel {
	private $_db; private $_i18n; private $_websoccer;
	public function __construct($db, $i18n, $websoccer) { $this->_db=$db; $this->_i18n=$i18n; $this->_websoccer=$websoccer; }
	public function renderView() { return (bool) getConfig('transferoffers_enabled'); }
	public function getTemplateParameters(bool $forcePresentation = false) {
		$userId = (int) $this->_websoccer->getUser()->id;
		$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$offerId = (int) $this->_websoccer->getRequestParameter('offer_id');
		$playerId = (int) $this->_websoccer->getRequestParameter('id');
		if ($forcePresentation && !$offerId) { $offerId = $playerId; }
		$pad = $this->_websoccer->getRequestParameter('fmpad_room') === '1' && $userId > 0;
		if ($pad) {
			(new FmPadService($this->_db, $this->_websoccer, $this->_i18n))->assertApp('transfers');
		}
		$padParameters = ['negotiation_pad'=>$pad,'negotiation_user'=>$userId,'negotiation_club'=>$clubId];
		$offer = null;
		$archive = null;
		if ($offerId > 0) {
			$offer = TransferNegotiationService::getOffer($this->_db, $offerId);

			// A completed offer is intentionally deleted. Its immutable presentation
			// payload remains addressable by offer_id, allowing the completion action
			// to use this already cached page instead of requiring a cache rebuild for
			// the new transfer-completed page.
			if (!$offer) {
				$hype = isset($_SESSION['transfer_completion_presentations'][$offerId]) && is_array($_SESSION['transfer_completion_presentations'][$offerId])
					? $_SESSION['transfer_completion_presentations'][$offerId] : null;
				if (is_array($hype) && (int)($hype['buyer_user_id'] ?? 0) !== $userId) { $hype = null; }
				if (!$hype && class_exists('TransferHypeService') && TransferHypeService::buyerUserId($this->_db, $offerId) === $userId) {
					$hype = TransferHypeService::get($this->_db, $offerId);
				}
				$archive = TransferNegotiationService::managesClub($this->_db, $clubId, $userId)
					? TransferNegotiationService::archivedOffer($this->_db, $offerId, $clubId) : null;
				$offer = $archive['offer'] ?? null;
				if (!$offer && is_array($hype) && TransferNegotiationService::managesClub($this->_db,$clubId,$userId)
						&& $clubId === (int) ($hype['new_club']['id'] ?? 0)) {
					return $padParameters + array('transfer_hype' => $hype, 'transfer_presentation' => true,
						'transfer_overview_url' => $this->_websoccer->getInternalUrl('transferoffers', 'tab=completed'));
				}
				if (!$offer) { throw new Exception(getMessage('transferoffer_err_request_not_found')); }
			}
		} elseif ($playerId > 0) {
			$r = $this->_db->querySelect('*', 'transfer_offer', 'player_id = %d AND rejected_date = 0 AND (sender_club_id = %d OR receiver_club_id = %d) ORDER BY id DESC', array($playerId, $clubId, $clubId), 1);
			$offer = $r ? $r->fetch_array() : null;
			if ($r) { $r->free(); }
		}
		if ($offer && !$archive) {
			$offer = TransferNegotiationService::roomAccess($this->_db, (int) $offer['id'], $clubId, $userId);
			if (!$offer) { throw new Exception(getMessage('transferoffer_err_request_not_found')); }
		}

		if ($offer) { $playerId = (int) $offer['player_id']; $offerId = (int) $offer['id']; }
		if ($offer) {
			DirectTransfersDataService::hydrateExchangeListsForOfferView($this->_websoccer, $this->_db, $offer);
		}
		$player = $offer['archived_player'] ?? PlayersDataService::getPlayerById($this->_websoccer, $this->_db, $playerId);
		if (!$player) { throw new Exception(getMessage('transferoffer_err_request_not_found')); }
		$sellerClubId = $offer ? (int) $offer['receiver_club_id'] : DirectTransfersDataService::resolveSellerClubIdForIncomingOffer($this->_db, $player);
		$buyerClubId = $offer ? (int) $offer['sender_club_id'] : $clubId;
		$seller = $this->clubIdentity($sellerClubId);
		$buyer = $this->clubIdentity($buyerClubId);
		$showContract = $buyerClubId === $clubId && TransferNegotiationService::managesClub($this->_db,$clubId,$userId);
		$messages = $offer ? TransferNegotiationService::messages($this->_db, $offerId, 41, 0, $showContract) : array();
		$hasHistory = count($messages) > 40;
		if ($hasHistory) {
			array_shift($messages);
			$_SESSION['rmd_negotiation_csrf'] ??= bin2hex(random_bytes(24));
		}
		$canEditContract = $offer && !$archive && $buyerClubId === $clubId && (int) $offer['sender_user_id'] === $userId;
		$humanDeal = $offer && !$archive && TransferNegotiationService::isUserToUserOffer($this->_websoccer,$this->_db,$offer);
		$usesAi = $canEditContract && !$humanDeal;
		$retryAt = $usesAi ? TransferNegotiationService::playerReofferAfter($this->_db, $offer) : 0;
		$closed = $archive || ($offer && ((int) ($offer['rejected_date'] ?? 0) > 0
			|| (string) ($offer['admin_status'] ?? '') === 'pending' || TransferNegotiationService::isExpired($offer)));
		$ownPlayers = $archive ? array() : $this->playersForClub($buyerClubId, $playerId);
		$sellerPlayers = $archive ? array() : $this->playersForClub($sellerClubId, $playerId);
		$phase = $offer ? (string) ($offer['current_phase'] ?? TransferNegotiationService::PHASE_CLUB) : TransferNegotiationService::PHASE_CLUB;
		if ($offer
				&& (string) ($offer['club_status'] ?? '') === 'accepted'
				&& (string) ($offer['player_status'] ?? '') === 'accepted') {
			$phase = TransferNegotiationService::PHASE_COMPLETE;
		}
		$roomCsrf = '';
		if (!$closed && TransferNegotiationService::managesClub($this->_db,$clubId,$userId)) {
			if (empty($_SESSION['rmd_negotiation_csrf'])) {
				$_SESSION['rmd_negotiation_csrf'] = bin2hex(random_bytes(24));
			}
			$roomCsrf = $_SESSION['rmd_negotiation_csrf'];
		}
		$revisions = $offer ? TransferNegotiationService::revisions($this->_db, $offerId) : array();
		if (!$showContract) {
			$revisions = array_values(array_filter($revisions, static fn($r) => $r['phase'] !== TransferNegotiationService::PHASE_PLAYER));
		}
		if ($offer && !$archive) {
			$revisions = array_values(array_filter($revisions, static function (array $revision) use ($offer) {
				$max = $revision['phase'] === TransferNegotiationService::PHASE_CLUB ? $offer['room_club_revision'] : $offer['room_player_revision'];
				return (int) $revision['revision_number'] <= (int) $max;
			}));
		}
		$forecast = $canEditContract && DatabaseMigrationService::isMigrationApplied($this->_db, '202612050003')
			? RmdNegotiationFinance::forOffer($this->_db, $buyerClubId, $offer, $player) : null;
		$playerReply = null;
		if ($showContract && $offer && $phase !== TransferNegotiationService::PHASE_CLUB) {
			$reply = $this->_db->querySelect('rendered_text,created_at,message_key', 'transfer_negotiation_message',
				"offer_id = %d AND sender_type = 'player' ORDER BY id DESC", $offerId, 1);
			$playerReply = $reply->fetch_assoc() ?: null;
			$reply->free();
		}
		$budget = !$archive && $buyerClubId === $clubId ? (int) ($buyer['finanz_budget'] ?? 0) : null;
		$salarySum = null;
		if ($budget !== null && $offer && $phase !== TransferNegotiationService::PHASE_CLUB) {
			$result = $this->_db->querySelect('SUM(vertrag_gehalt) AS total','spieler','verein_id = %d',$clubId,1);
			$salarySum = (int) ($result->fetch_assoc()['total'] ?? 0);
			$result->free();
		}
		$signing = null;
		$hype = null;
		$stadium = '';
		$reversed = false;
		$presentation = false;
		$done = $archive && $archive['status'] === 'completed';
		if ($done || (!$archive && $offer && $phase === TransferNegotiationService::PHASE_COMPLETE)) {
			$signing = $offer['archived_signing'] ?? TransferSigningDataService::confirmations($offer,$revisions,$messages,$seller,$buyer);
			if ($done && !isset($offer['archived_signing'])) {
				$signing = array_replace($signing, ['seller_at'=>0,'buyer_at'=>0,'player_at'=>0,'signed_at'=>0]);
			}
			if ($done) {
				$seller = $offer['archived_signing']['seller'] ?? $seller;
				$buyer = $offer['archived_signing']['buyer'] ?? $buyer;
				$transferId = (int) ($archive['transfer_id'] ?? 0);
				if ($transferId > 0) {
					$result = $this->_db->querySelect('*','transfer','id = %d',$transferId,1);
					$transfer = $result->fetch_assoc();
					$result->free();
					$reversed = !empty($transfer['reversed_at']);
					$signing['executed_at'] = $signing['executed_at'] ?? (int) ($transfer['datum'] ?? 0);
					$signing['transfer_id'] = $transferId;
				}
				$signing['fanshop_days'] = !empty($signing['executed_at'])
					? max(0, min(14,(int) ceil(($signing['executed_at'] + 14 * 86400 - getNowAsTimestamp()) / 86400))) : 0;
				if (!empty($signing['installment_plan_id'])) {
					$plan = $this->_db->querySelect('seasons_total,seasons_paid','transfer_installment_plan','id = %d',$signing['installment_plan_id'],1);
					$row = $plan->fetch_assoc();
					$plan->free();
					if ($row) { $signing['remaining_installments'] = max(0, (int) $row['seasons_total'] - (int) $row['seasons_paid']); }
				}
				$presentation = !$reversed && ($forcePresentation || $this->_websoccer->getRequestParameter('presentation') === '1');
				if ($presentation && $showContract && class_exists('TransferHypeService')) {
					try { $hype = TransferHypeService::get($this->_db,$offerId); } catch (Throwable $ignored) {}
				}
				$stadiumClub = $presentation && !$showContract ? $sellerClubId : $buyerClubId;
				$result = $this->_db->querySelect('S.picture','stadion S JOIN verein V ON V.stadion_id=S.id','V.id = %d',$stadiumClub,1);
				$image = basename((string) ($result->fetch_assoc()['picture'] ?? ''));
				$result->free();
				if ($image && is_file(BASE_FOLDER.'/uploads/stadium/'.$image)) {
					$stadium = 'uploads/stadium/'.rawurlencode($image);
				}
			} elseif ($showContract) {
				$due = !empty($offer['loan_enabled']) ? (int) ($offer['loan_fee'] ?? 0)
					: AdvancedTransferDataService::firstInstallmentAmount($offer['offer_amount'], $offer['installment_seasons'] ?? 1);
				$signing['issues'] = [];
				if (!empty($signing['seller_actor']) && (int) $seller['user_id'] !== $signing['seller_actor']) {
					$signing['issues'][] = 'Der abgebende Verein benötigt nach dem Managerwechsel eine erneute Freigabe.';
				}
				if ($due > $budget) { $signing['issues'][] = 'Das Transferbudget reicht für die bei Abschluss fällige Zahlung nicht aus.'; }
				if ((int) $player['team_id'] !== $sellerClubId
						&& DirectTransfersDataService::resolveSellerClubIdForIncomingOffer($this->_db,$player) !== $sellerClubId) {
					$signing['issues'][] = 'Der Spieler steht beim abgebenden Verein nicht mehr zur Verfügung.';
				}
			}
		}
		return $padParameters + array(
			'negotiation_offer'=>$offer, 'negotiation_signing'=>$signing, 'negotiation_show_contract'=>$showContract,
			'negotiation_signing_view'=>$presentation, 'negotiation_signing_hype'=>$hype, 'negotiation_reversed'=>$reversed, 'negotiation_stadium'=>$stadium,
			'negotiation_offer_id'=>$offerId, 'player'=>$player,
			'seller'=>$seller, 'buyer'=>$buyer, 'negotiation_messages'=>$messages,
			'buyer_players'=>$ownPlayers, 'seller_players'=>$sellerPlayers,
			'negotiation_phase'=>$phase,
			'negotiation_player_reply'=>$playerReply,
			'negotiation_human_deal'=>$humanDeal,
			'negotiation_manager_chat'=>$humanDeal && !$closed && $phase === TransferNegotiationService::PHASE_CLUB,
			'negotiation_salary_sum'=>$salarySum,
			'can_resubmit'=>($canEditContract && !TransferNegotiationService::isExpired($offer) && (int) ($offer['rejected_allow_alternative'] ?? 0) > 0),
			'negotiation_csrf'=>$roomCsrf,
			'negotiation_has_history'=>$hasHistory,
			'negotiation_history_csrf'=>$hasHistory ? $_SESSION['rmd_negotiation_csrf'] : '',
			'negotiation_forecast'=>$forecast,
			'negotiation_budget'=>$budget,
			'negotiation_expired'=>($offer && TransferNegotiationService::isExpired($offer)),
			'is_buyer'=>(!$closed && $roomCsrf !== '' && $buyerClubId === $clubId && (!$offer || $canEditContract)),
			'is_seller'=>(!$closed && $sellerClubId === $clubId),
			'own_existing_contract'=>($sellerClubId === $clubId && !$archive),
			'negotiation_reoffer_after'=>$retryAt, 'negotiation_archive'=>$archive,
			'negotiation_club_revision'=>$offer && !$archive ? (int) $offer['room_club_revision'] : 0,
			'negotiation_player_revision'=>$offer && !$archive ? (int) $offer['room_player_revision'] : 0,
			'negotiation_revisions'=>$revisions,
			'negotiation_terms'=>$offer ? TransferNegotiationService::clubTerms($offer) : array(),
			'offer_mode'=>$offer ? (((string)($offer['loan_enabled']??'0')==='1')?'loan':'buy') : (((string)$this->_websoccer->getRequestParameter('offer_mode')==='loan')?'loan':'buy'),
		);
	}
	private function clubIdentity($clubId) {
		$sql = 'SELECT V.id,V.name,V.bild,V.finanz_budget,V.user_id,U.nick,U.picture,U.email FROM verein V LEFT JOIN user U ON U.id=V.user_id WHERE V.id=' . (int) $clubId . ' LIMIT 1';
		$q = @$this->_db->connection->query($sql); $row = $q ? $q->fetch_array() : array(); if ($q) { $q->free(); }
		$row['manager_name'] = (int)($row['user_id']??0)>0 ? (string)($row['nick']??'Manager') : 'Vereinsführung';
		$row['manager_picture'] = (int)($row['user_id']??0)>0 ? UsersDataService::getUserProfilePicture($this->_websoccer, (string)($row['picture']??''), (string)($row['email']??''), 96) : '';
		return $row;
	}
	private function playersForClub($clubId, $exceptId) {
		$out=array(); $q=@$this->_db->connection->query('SELECT id,vorname,nachname,kunstname AS pseudonym,position_main,w_staerke,marktwert FROM spieler WHERE verein_id='.(int)$clubId.' AND status=\'1\' AND id<>'.(int)$exceptId.' ORDER BY w_staerke DESC,nachname ASC LIMIT 80');
		while($q && ($r=$q->fetch_array())) { $r['display_name']=trim((string)($r['pseudonym']??''))!==''?(string)$r['pseudonym']:trim((string)$r['vorname'].' '.(string)$r['nachname']); $out[]=$r; }
		if($q){$q->free();} return $out;
	}
}
