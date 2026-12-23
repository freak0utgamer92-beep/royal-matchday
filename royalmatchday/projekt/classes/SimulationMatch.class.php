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
 * Holds the state of a match during a match simulation.
 * 
 * @author Ingo Hofmann
 */
class SimulationMatch {
    /** Optional in-memory observer for isolated simulation statistics. */
    public ?Closure $laboratoryEventObserver = null;
    public ?RmdLabCoverage $laboratoryCoverage = null;
    public $substitutionRules = null;
    public $substitutionWindows = array();
    public $substitutionInterval = false;
    /** Versioned spatial candidate state; enabled only by DiscreteSpatialMatchStrategy. */
    public $spatialState=null;
    public $runtimeRevision=null;
    public $runtimeNeedsReload=false;

	/**
	 * @var int match ID
	 */
	public $id;
	public bool $ticketSettlementInTransaction = false;
	/** Output-only editorial state; never used to choose gameplay outcomes. */
	public $tickerV2PhaseState = null;
	public $tickerV2TacticalChange = null;
	/** Bounded editorial aggregate, restored from ledger checkpoints, never gameplay input. */
	public $matchEditorialState = null;
	public $editorialMatchFacts = array();
	
	/**
	 * @var string match type, as defined in the database.
	 */
	public $type;
	
	/**
	 * @var SimulationTeam home team.
	 */
	public $homeTeam;
	
	/**
	 * @var SimulationTeam guest team.
	 */
	public $guestTeam;
	
	/**
	 * @var int current simulation minute (= how many minutes have been simulated so far + 1).
	 */
	public $minute;
	
	/**
	 * @var boolean TRUE if penaly shooting shall be simulated in case there is no winner.
	 */
	public $penaltyShootingEnabled;
	/** @var string regular|extra_time|penalties|draw */
	public $decisionType = '';
	/** @var boolean TRUE only while the deciding penalty shootout is running. */
	public $isPenaltyShootout = FALSE;
	/** @var int shootout goals; never part of the official match score. */
	public $shootoutHomeGoals = 0;
	public $shootoutGuestGoals = 0;
	/** @var int stable whistle minutes and score snapshots for timeline chapters. */
	public $regularTimeEndMinute = 0;
	public $extraTimeEndMinute = 0;
	/** @var boolean TRUE after a tied knockout match entered extra time. */
	public $extraTimeStarted = FALSE;
	/** @var int actually simulated added time for the first half. */
	public $firstHalfStoppageMinutes = 0;
	/** @var int actually simulated added time after minute 105. */
	public $extraFirstHalfStoppageMinutes = 0;
	/** @var boolean real-time presentation may pause the scheduler at half-time. */
	public $livePresentationEnabled = FALSE;
	/** @var int unix timestamp until which the live scheduler waits at half-time. */
	public $livePauseUntil = 0;
	public $homeGoalsAfter90 = 0;
	public $guestGoalsAfter90 = 0;
	public $homeGoalsAfter120 = 0;
	public $guestGoalsAfter120 = 0;
	
	/**
	 * @var boolean TRUE if match has been fully simulated.
	 */
	public $isCompleted;
	
	/**
	 * @var string cup name in case it is a cup match.
	 */
	public $cupName;
	
	/**
	 * @var string cup round name in case it is a cup match.
	 */
	public $cupRoundName;
	
	/**
	 * @var string cup round group name in case it is a cup match.
	 */
	public $cupRoundGroup;

	/**
	 * @var int Liga- bzw. Gruppen-Spieltag aus spiel.spieltag (für Wettbewerbs-/Phasenlogik).
	 */
	public $matchday = 0;
	
	/**
	 * @var boolean TRUE if all tickets are sold. FALSE otherwise.
	 */
	public $isSoldOut;

	/**
	 * @var int|null dynamic strength bonus for home team from occupancy.
	 */
	public $homeFieldStrengthBonus = null;
	
	/**
	 * @var SimulationPlayer player who currently has the ball.
	 */
	private $playerWithBall;
	
	/**
	 * @var SimulationPlayer player who previously had the ball. Will be stored in order to identfy goal assists.
	 */
	private $previousPlayerWithBall;
	
	/**
	 * @var boolean TRUE if stadium is not home team's one.
	 */
	public $isAtForeignStadium;

	/** @var boolean Konter-Schuss: Liveticker-Varianten mit höherem Gewicht */
	public $tickerShotCounter = FALSE;

	/** @var boolean Fehlpass nach langem Spiel: Liveticker-Varianten */
	public $tickerPassLongBall = FALSE;

	/** @var bool Kennzeichnet ein Duel direkt vor einem Abschluss */
	public $tickerPreShotDuel = FALSE;
	/** @var bool Ergebnis des Pre-Shot-Duells */
	public $tickerPreShotDuelWon = FALSE;
	/** @var string Gegnername aus Pre-Shot-Duell */
	public $tickerPreShotDuelOpponent = '';
	/** @var bool Seitenwechsel-/Zonenwechsel-Hinweis */
	public $tickerZoneSwitch = FALSE;
	/** @var bool Schuss geblockt, daraus Konteransatz */
	public $tickerBlockedShotCounter = FALSE;
	/** @var bool Fehlabschluss war aufs Tor (für Statistik/Ticker-Konsistenz) */
	public $tickerShotOnTarget = FALSE;
	/** @var bool Abschluss aus dem Strafraum */
	public $tickerShotInsideBox = FALSE;
	/** @var bool Abschluss war eine Großchance */
	public $tickerBigChance = FALSE;
	/** @var string Physisch simuliertes Schussergebnis für die Textkategorie */
	public $tickerShotOutcome = '';
	/** @var string Exact contacted frame part: post or crossbar. */
	public $tickerFramePart = '';
	/** @var string Vor dem Ergebnis festgelegte Abschlusstechnik */
	public $tickerFinishType = '';
	/** @var string Semantische Vorbereitung: cross|long_ball|goalkeeper_long_ball */
	public $tickerAssistType = '';
	/** @var string Simulierte Torursache, z. B. Konter oder Torwartfehler */
	public $tickerGoalFlavor = '';
	/** @var int Physisch bestimmte Schussdistanz in Metern */
	public $tickerShotDistanceM = 0;
	/** @var bool Abpraller bleibt fuer einen Folgeabschluss aktiv */
	public $tickerReboundActive = FALSE;
	/** @var string goalkeeper|post|block */
	public $tickerReboundOrigin = '';
	/** @var int */
	public $tickerReboundTeamId = 0;
	/** @var int */
	public $tickerReboundMinute = 0;
	/** @var SimulationPlayer|null Verteidiger, der ein Eigentor verursacht */
	public $tickerOwnGoalPlayer = null;
	/** @var bool Ein echter Vorteil laeuft oder wird zum ruhenden Ball zurueckgenommen */
	public $tickerAdvantageActive = FALSE;
	/** @var int */
	public $tickerAdvantageTeamId = 0;
	/** @var int */
	public $tickerAdvantageMinute = 0;
	/** @var bool */
	public $tickerAdvantagePendingRestart = FALSE;
	/** @var array<int,int> Letzter echter KI-Taktikwechsel je Team */
	public $lastTacticalChangeMinuteByTeam = array();
	/** @var array<int,int> Anzahl echter KI-Taktikwechsel je Team */
	public $tacticalChangeCountByTeam = array();
	/** @var array<int,int> Letzte unabhaengige KI-Coachbewertung je Team */
	public $lastAiCoachDecisionMinuteByTeam = array();
	/** @var array<int,array<string,int>> Matchtemporare KI-Coach-Persoenlichkeit je Team */
	public $aiCoachPersonalityByTeam = array();
	/** @var array<int,int> Geplante KI-Wechsel je Team */
	public $aiCoachSubstitutionCountByTeam = array();
	/** @var array<int,int> Letzte KI-Wechselbewertung je Team */
	public $aiCoachLastSubstitutionReviewMinuteByTeam = array();
	/** @var int Letzte sichtbare, aus Matchdaten belegte Taktikbeobachtung */
	public $tacticalObservationLastMinute = -20;
	/** @var int Anzahl taktischer Beobachtungen im Spiel */
	public $tacticalObservationCount = 0;
	/** @var array<string,int> Rotation je Kategorie und Mannschaft */
	public $tacticalObservationCategoryCounts = array();
	/** @var array<int,array<string,mixed>> Basiswerte für verzögerte Änderungsbewertung */
	public $tacticalObservationChangeSnapshots = array();
	/** @var string Semantische Ursache eines Fehlpasses */
	public $tickerPassFlavor = '';
	/** @var array<string,int> Sichtbare Tickeraktionen je Kategorie im laufenden Spiel */
	public $tickerActionTypeCounts = array();
	/** @var array<int,string> Letzte sichtbare Tickeraktionen zur sanften Wiederholungsbremse */
	public $tickerRecentActionTypes = array();
	/** @var bool Vorheriges Dribbling hat den Abschluss/Pass vorbereitet */
	public $tickerDribbleCreatedSpace = FALSE;
	/** @var string Ergebnis einer VAR-Prüfung nach einem vermeintlichen Nicht-Tor */
	public $tickerVarNoGoalDecision = '';
	/** @var string Ergebnis einer VAR-Prüfung nach einem Treffer */
	public $tickerVarGoalDecision = '';
	/** @var string Prüfgrund: offside|foul|general */
	public $tickerVarGoalReason = '';
	/** @var int Sichtbare VAR-Pruefungen im gesamten Spiel */
	public $varVisibleReviews = 0;
	/** @var int Bestaetigte Feldentscheidungen nach sichtbarer Pruefung */
	public $varConfirmedDecisions = 0;
	/** @var int Durch VAR geaenderte Feldentscheidungen */
	public $varChangedDecisions = 0;
	/** @var array<string,int> Sichtbare Pruefungen nach Regelbereich */
	public $varReviewKinds = array();
	/** @var array<string,int> Gruende sichtbarer Torpruefungen */
	public $varGoalReasons = array();
	/** @var int Aberkannte vermeintliche Tore */
	public $varGoalOverturns = 0;
	/** @var int Nach uebersehenem Vorfall neu gegebene Elfmeter */
	public $varPenaltyAwardsAfterReview = 0;
	/** @var int Durch VAR zurueckgenommene Elfmeter */
	public $varPenaltyOverturns = 0;
	/** @var string Torlinientechnik-Entscheidung der laufenden Szene: goal|no_goal */
	public $tickerGoalLineDecision = '';
	/** @var int Sichtbare Torlinientechnik-Entscheidungen */
	public $goalLineVisibleDecisions = 0;
	/** @var int Durch Torlinientechnik bestaetigte Tore */
	public $goalLineGoalDecisions = 0;
	/** @var int Durch Torlinientechnik bestaetigte Nicht-Tore */
	public $goalLineNoGoalDecisions = 0;
	/** @var int Team, dessen Pressing-Ballgewinn den laufenden Konter ausgelöst hat */
	public $tickerPressingChainTeamId = 0;
	/** @var int Minute des Pressing-Ballgewinns */
	public $tickerPressingChainMinute = 0;
	/** @var int Ereignissequenz beim Pressing-Ballgewinn */
	public $tickerPressingChainEventSequence = 0;
	/** @var int Spieler-ID des letzten defensiven Fehlers, der zu einer Chance führen kann */
	public $tickerLastDefErrorPlayerId = 0;
	/** @var int Team-ID des Fehlerspielers */
	public $tickerLastDefErrorTeamId = 0;
	/** @var int Minute des letzten Fehlers */
	public $tickerLastDefErrorMinute = 0;
	/** @var SimulationPlayer|null Direkter Verursacher des letzten defensiven Fehlers */
	public $tickerLastDefErrorPlayer = null;
	/** @var bool Späte Standardsituation: eigener Torwart rückt mit nach vorne */
	public $tickerGoalyRushSetPiece = FALSE;
	/** @var string Name des aufgerückten Torwarts */
	public $tickerGoalyRushName = '';
	/** @var bool Nach Ecke/FK: Torwart war Angriffsziel — Torwarttor-Ticker bei Treffer */
	public $tickerGoalyRushPendingGoal = FALSE;
	/** @var bool Treffer direkt aus einer Eckball-Situation */
	public $tickerCornerGoal = FALSE;
	/** @var bool Eckballtor entstand aus einer klar zurechenbaren Hereingabe */
	public $tickerCornerAssistGoal = FALSE;
	/** @var string Elfmeter-Variante: nach_vorteil|var|var_hand|anlauf_erfolg|anlauf_miss */
	public $tickerPenaltyFlavor = '';
	/** @var string Karten-Variante (gelb/rot/gelb_rot) */
	public $tickerCardFlavor = '';
	/** @var string Freistoß-Variante: per_direkt|nach_vorteil|mauer_um */
	public $tickerFreeKickFlavor = '';
	/** @var int Anzahl ausgegebener Karten-Ticker in diesem Spiel (Cap über sim_max_cards_per_match) */
	public $cardsEmittedThisMatch = 0;
	/** @var bool Freistoßtor nach Vorlage (indirekter Standard) */
	public $tickerFreeKickAssistGoal = FALSE;
	/** @var SimulationPlayer|null Ziel-/Torschütze beim indirekten Freistoß */
	public $tickerFreeKickAssistScorer = null;
	/** @var SimulationPlayer|null Zielspieler einer indirekten Freistoßhereingabe */
	public $tickerFreeKickTarget = null;
	/** @var SimulationPlayer|null Klärender Verteidiger einer Freistoßhereingabe */
	public $tickerFreeKickDefender = null;
	/** @var string Physischer Eckballausgang */
	public $tickerCornerOutcome = '';
	/** @var SimulationPlayer|null Ausführender Spieler der aktuellen Ecke */
	public $tickerCornerTaker = null;
	/** @var SimulationPlayer|null Klärender Verteidiger bei einer Ecke */
	public $tickerCornerDefender = null;
	/** @var SimulationPlayer|null Gegnertorwart bei einer Ecke */
	public $tickerCornerGoalkeeper = null;
	/** @var bool Die Standardabwehr lässt einen spielbaren zweiten Ball zu */
	public $tickerSecondBallPending = FALSE;
	/** @var string Ursprung des zweiten Balls: corner|free_kick|cross */
	public $tickerSecondBallOrigin = '';
	/** @var SimulationPlayer|null Spieler, der den zweiten Ball erreicht */
	public $tickerSecondBallPlayer = null;
	/** @var bool Gegentor nach aufgerücktem Torwart bei Standard */
	public $tickerGoalyRushConcededGoal = FALSE;
	/** @var int Distanz des Leere-Tor-Abschlusses in Metern */
	public $tickerGoalyRushConcededDistanceM = 0;
	/** @var bool Spätes, potenziell spielentscheidendes Tor gefallen */
	public $tickerLateDeciderGoal = FALSE;
	/** @var int Minute des späten Entscheidungstores */
	public $tickerLateDeciderMinute = 0;
	/** @var bool Spiel wurde nach spätem Entscheidungstor direkt abgepfiffen */
	public $endedByLateDeciderWhistle = FALSE;
	/** @var bool Tabellenkontext: Meisterschaft/Spitze rechnerisch relevant */
	public $stakesTitleRace = FALSE;
	/** @var bool Tabellenkontext: Aufstieg/obere Marker rechnerisch relevant */
	public $stakesPromotionRace = FALSE;
	/** @var bool Tabellenkontext: Abstieg/untere Marker rechnerisch relevant */
	public $stakesRelegationRace = FALSE;
	/** @var bool Parallele Spieltags-Simulation (Live-Tabelle-Einfluss) */
	public $stakesSimultaneousMatchday = FALSE;

	/** @var string sunny|cloudy|rain|snow */
	public $weatherType = 'sunny';
	/** @var int */
	public $weatherTempC = 20;
	public float $campusFrostProtection = 0.0;
	/** @var int */
	public $weatherWindKmh = 10;
	/** @var string summer|autumn|winter|spring */
	public $weatherSeasonPhase = 'summer';
	/** @var int 1 wenn bereits Live-Wetterwechsel ausgelöst */
	public $weatherLiveEventDone = 0;

	/** @var array<string,mixed>|null Profil des Schiedsrichters für die Simulation */
	public $refereeProfile = null;

	/** @var string early|mid|late */
	public $phase = 'early';

	/** @var string 9-zone token: AL,AM,AR,ML,MM,MR,DL,DM,DR */
	public $zone = 'MM';

	/** @var string previous zone token */
	public $previousZone = 'MM';

	/** @var int underdog bonus (0..12) for home team */
	public $upsetBonusHome = 0;

	/** @var int underdog bonus (0..12) for guest team */
	public $upsetBonusGuest = 0;

	/**
	 * Pro Spiel einmal gesetzt: beeinflusst Schuss-/Offensivwahrscheinlichkeit (mehr Streuung zwischen Partien).
	 * @var int|null
	 */
	public $paceShootBias = null;

	/** Productive standard ticker: coherent event and attack sequence state. */
	public $standardEventSequence = 0;
	/** Physical ordinal is independent of commentary rows; serialized on resume. */
	public $physicalEventSequence = 0;
	public $physicalEventHistory = array();
	public $editorialRandomSequence = 0;
	public $discretePassResolution = null;
	/** Testable presentation policy; never read by a physical decision. */
	public $editorialOutputPolicy = 'normal';
	/** Match-owned native MT state, serialized with the model (PHP >= 8.2). */
	public $physicalRandomEngine = null;
	public $physicalRandomSeed = null;
	public $physicalContactSequence = 0;
	public $physicalContactSamples = array();
	public $pendingPhysicalContacts = array();
	public $stoppageInterruptions = array();
	public $standardAttackSequence = 0;
	public $standardSceneSequence = 0;
	public $standardCurrentAttackId = 0;
	public $standardCurrentAttackTeamId = 0;
	public $standardCurrentSceneId = 0;
	public $standardCurrentAttackStartReason = '';
	public $standardCurrentEvent = array();
	public $standardAttackEvents = array();
	public $standardEventHistory = array();
	/** Persisted through the physical event ledger; no extra gameplay RNG. */
	public $v21PrematchDecision = array();
	public $v21RestartCauseEventId = 0;
	public $v21PenaltyAwardEventId = 0;
	public $v21ReboundSourceEventId = 0;
	public $v21ReboundRecipientId = 0;
	/** Bounded assignment observations, not invented football actions. Flushed into the next physical record. */
	public $v21PendingBallTransitions = array();
	public $possessionPhaseState = array();
	public $physicalActionSequence=0;
	public $physicalActionStack=array();
	public $physicalActionReceipts=array();
	public $pendingPhysicalActionReceipts=array();
	public $droppedPhysicalActionReceipts=0;
	public $v21DroppedBallTransitions = 0;
	public $shootoutAttempt = 0;
	public $shootoutAttemptsHome = 0;
	public $shootoutAttemptsGuest = 0;
	public $decisionIncident = array();
	public $cardEventHistory = array();
	/** @var bool Opt-in diagnostics for isolated mass simulations. */
	public $collectTacticTelemetry = FALSE;
	/** @var array Per-action tactic samples collected only when explicitly enabled. */
	public $tacticTelemetry = array();
	/** @var array<string,array<int,int>> Bereits verwendete Kontextvarianten je Textfamilie. */
	public $standardContextVariantUsage = array();
	public $standardTeamMetrics = array();
	public $standardMatchPlans = array();
	/** Dynamic snapshots shared by simulation, standard ticker and match hub. */
	public $standardLiveState = array();
	public $standardCurrentPhase = 'ruhiger_spielaufbau';
	public $standardPhaseLastMinute = -1;

	/** Dynamic match-flow state; normal possession may deliberately produce no relevant event. */
	public $tickerFlowPhase = 'controlled';
	public $tickerFlowReason = 'slow_buildup';
	public $tickerLastShotMinute = 0;
	public $tickerLastMajorEventMinute = 0;
	public $tickerLastQuietCommentMinute = -20;
	public $tickerQuietCommentCount = 0;
	public $tickerQuietPossessionCount = 0;
	public $tickerLastPhaseCommentMinute = -20;
	public $tickerPhaseCommentCount = 0;
	public $tickerPhaseCommentLastByCategory = array();
	/** @var int|null Matchweite Foul-/Karten-Temperatur fuer mehr Varianz ohne hoeheren Grundtakt. */
	public $tickerPhysicalityMoodPct = null;
	/** @var int|null Kartenlinie innerhalb der Match-Temperatur; ruhigere und hitzigere Spiele streuen staerker. */
	public $tickerDisciplineMoodPct = null;
	/** @var int Sichtbare kurze Behandlungspausen ohne echte Verletzung. */
	public $tickerTreatmentCount = 0;
	/** @var int Letzte Minute einer Behandlungspause. */
	public $tickerLastTreatmentMinute = -20;
	/** @var string foul|sprint|shot|cross|pass */
	public $tickerTreatmentCause = '';
	/** @var string FIT, TEMPORARY_DISCOMFORT, PLAYING_HURT, SUB_RECOMMENDED, SUB_REQUIRED */
	public $tickerTreatmentState = '';
	/** @var string Konkrete Liveticker-Kategorie fuer die laufende Behandlungsszene. */
	public $tickerTreatmentCategory = '';
	/** @var string Medizinischer Mechanismus fuer Kontexttexte und Diagnosepool. */
	public $tickerTreatmentMechanism = '';
	/** @var string Betroffene Koerperzone fuer Kontexttexte und Diagnosepool. */
	public $tickerTreatmentBodyZone = '';
	/** @var string Kontaktart fuer Kontexttexte und Diagnosepool. */
	public $tickerTreatmentContactType = '';
	/** @var int Kontakthaerte/medizinischer Schwerekontext 0-100. */
	public $tickerTreatmentImpactSeverity = 0;
	/** @var array<int,array<string,mixed>> Geplante medizinische Folgehinweise ohne neue Verletzung. */
	public $tickerTreatmentFollowUps = array();
	/** @var array<int,int> Letzte sichtbare medizinische Szene je Spieler. */
	public $tickerTreatmentLastMinuteByPlayer = array();
	/** @var array<string,int> Letzte medizinische Folge je Spieler/Status. */
	public $tickerTreatmentLastStateMinute = array();
	/** @var array<int,int> Anzahl medizinischer Folgehinweise je Spieler. */
	public $tickerTreatmentFollowUpCountByPlayer = array();
	/** @var array<int,array<int,array<string,mixed>>> Sichtbare medizinische Ereignisse je Spieler fuer Verletzungszusammenhaenge. */
	public $tickerMedicalHistoryByPlayer = array();
	/** @var array<int,array<string,mixed>> Medizinische Vorgeschichte des aktuell gemeldeten Verletzten. */
	public $tickerInjuryPriorMedicalEvents = array();
	/** @var bool Der laufende Abschluss ist ein echtes Duell Angreifer gegen Torwart. */
	public $tickerOneVsOne = FALSE;

	/** @var array<int,int> zuletzt genutzte neue Kommentar-Templates */
	public $commentaryRecentTemplateIds = array();

	/** @var array<int,string> Cooldown-Gruppen gegen wiederholte Tickerformulierungen */
	public $commentaryCooldownGroups = array();

	/** @var array<string,int> Sichtbare Ambient-Ticker je Ereignisart */
	public $tickerAmbientTypeCounts = array();

	/** @var array<string,int> Letzte sichtbare Minute je Ambient-Ereignisart */
	public $tickerAmbientLastMinute = array();

	/** @var array<int,int> Zuletzt in Ambient-Szenen genannte Spieler gegen monotone Tickerauswahl */
	public $tickerAmbientRecentPlayerIds = array();

	/** @var int Anzahl realer Tickeraktionen fuer Story-Layer */
	public $storyActionCount = 0;

	/** @var int Team-ID der aktuellen Story-Druckphase */
	public $storyRunTeamId = 0;

	/** @var int Laenge der aktuellen Story-Druckphase */
	public $storyRunLength = 0;

	/** @var int Letzte Minute mit zusaetzlichem Story-Kommentar */
	public $storyLastMinute = 0;

	/** @var array<string,int> Letzte Minute je Story-Gruppe */
	public $storyLastMinuteByGroup = array();

	/** @var int Gefaehrlichkeitskonto Heimteam fuer Story-Kommentare */
	public $storyDangerHome = 0;

	/** @var int Gefaehrlichkeitskonto Gastteam fuer Story-Kommentare */
	public $storyDangerGuest = 0;

	/** @var int Laufende interne Angriffs-ID fuer zusammenhaengende Story-Szenen */
	public $storyAttackId = 0;

	/** @var int Team-ID des aktuellen Angriffs */
	public $storyAttackTeamId = 0;

	/** @var int Minute, in der der aktuelle Angriff begonnen hat */
	public $storyAttackStartMinute = 0;

	/** @var int Letzte Minute mit Aktion im aktuellen Angriff */
	public $storyAttackLastMinute = 0;

	/** @var int Anzahl Aktionen im aktuellen Angriff */
	public $storyAttackStep = 0;

	/** @var int Gefahrwert des aktuellen Angriffs */
	public $storyAttackDanger = 0;

	/** @var array<int,string> Aktionsarten im aktuellen Angriff */
	public $storyAttackActions = array();

	/** @var string Aktuell erkannter Spielcharakter */
	public $storyMatchCharacter = '';

	/** @var array<int,array<string,int>> Spieler-Gedaechtnis fuer Wiedererkennung */
	public $storyPlayerMemory = array();

	/** @var int Laufende interne Szenen-ID fuer zusammenhaengende Spielphasen */
	public $storySceneId = 0;

	/** @var int Team-ID der aktuellen Szene */
	public $storySceneTeamId = 0;

	/** @var int Startminute der aktuellen Szene */
	public $storySceneStartMinute = 0;

	/** @var int End-/letzte Aktionsminute der aktuellen Szene */
	public $storySceneEndMinute = 0;

	/** @var int Gefahrwert der aktuellen Szene */
	public $storySceneDanger = 0;

	/** @var string Angriffstyp der aktuellen Szene */
	public $storySceneAttackType = 'build_up';

	/** @var string Abschluss/Ergebnis der aktuellen Szene */
	public $storySceneResult = 'open';

	/** @var array<int,string> Aktionen der aktuellen Szene */
	public $storySceneActions = array();

	/** @var array<string,int|string|array|bool> Vollstaendige Akte der aktuellen Match-Szene */
	public $storyCurrentScene = array();

	/** @var array<int,array<string,int|string|array|bool>> Archiv markanter Match-Szenen fuer Spielbericht und Analyse */
	public $storySceneArchive = array();

	/** @var array<string,int|string|array> Letzte erkannte Torentstehung */
	public $storyLastGoalCause = array();

	/** @var array<string,int> Letzte Minute je Szenen-Kommentargruppe */
	public $storySceneLastMinuteByGroup = array();

	/** @var int Team-ID im aktuellen PressureMode */
	public $storyPressureTeamId = 0;

	/** @var int Anzahl aufeinanderfolgender Druck-Szenen */
	public $storyPressureLevel = 0;

	/** @var int ControlScore Heimteam */
	public $storyControlHome = 50;

	/** @var int ControlScore Gastteam */
	public $storyControlGuest = 50;

	/** @var array<string,array<string,int|string>> Wiederkehrende direkte Duelle */
	public $storyDuelMemory = array();

	/** @var array<int,array<string,int|string>> Playstyle-Gedaechtnis pro Spieler fuer Wiedererkennung */
	public $storyPlaystyleMemory = array();

	/** @var array<string,int> Letzte Minute je Playstyle-Kommentargruppe */
	public $storyPlaystyleLastMinuteByGroup = array();

	/** @var array<int,array<string,int|string>> Taktik-Gedaechtnis je Team */
	public $storyTacticMemory = array();

	/** @var array<string,int> Letzte Minute je Taktik-Kommentargruppe */
	public $storyTacticLastMinuteByGroup = array();

	/** @var array<string,int|string> Wetter-Gedaechtnis fuer wiederkehrende Spielbedingungen */
	public $storyWeatherMemory = array();

	/** @var array<string,int> Letzte Minute je Wetter-Kommentargruppe */
	public $storyWeatherLastMinuteByGroup = array();

	/** @var array<string,int|string|bool> Kontext des Spiels fuer Wettbewerb, Tabelle und Bedeutung */
	public $storyMatchContext = array();

	/** @var array<string,int|string> Kontext-Gedaechtnis fuer wiederkehrende Bedeutungs-Kommentare */
	public $storyContextMemory = array();

	/** @var array<string,int> Letzte Minute je Kontext-Kommentargruppe */
	public $storyContextLastMinuteByGroup = array();

	/** @var array<string,int|string|array> Kommentatoren-Gedaechtnis fuer Muster, Erwartungen, Helden und Krisen */
	public $storyNarrativeMemory = array();

	/** @var array<string,int> Letzte Minute je dynamischer Erzaehl-Kommentargruppe */
	public $storyNarrativeLastMinuteByGroup = array();

	/** @var array<string,int|string|array> Mentalitaets-Gedaechtnis fuer Teams, Spieler und emotionale Spielzustaende */
	public $storyMentalityMemory = array();

	/** @var array<string,int> Letzte Minute je Mentalitaets-Kommentargruppe */
	public $storyMentalityLastMinuteByGroup = array();

	/** @var array<string,int|string|array|bool> Langzeit-Narrative fuer Spieler, Vereine, Serien und Rekorde */
	public $storyLongTermNarrativeMemory = array();

	/** @var array<string,int> Letzte Minute je Langzeit-Narrativ-Kommentargruppe */
	public $storyLongTermNarrativeLastMinuteByGroup = array();

	/** @var array<string,int|string|array|bool> TV-Regie-Gedaechtnis fuer Rhythmus, Episoden und Highlight-Modus */
	public $storyDirectorMemory = array();

	/** @var array<string,int> Letzte Minute je Director-Kommentargruppe */
	public $storyDirectorLastMinuteByGroup = array();

	/** @var int Laufende interne Episode fuer die TV-Regie */
	public $storyDirectorEpisodeId = 0;

	/** @var string Aktueller Episode-Typ der TV-Regie */
	public $storyDirectorEpisodeType = 'opening';

	/** @var int Aktueller DramaScore der TV-Regie */
	public $storyDirectorDramaScore = 20;

	/** @var int Bis zu dieser Minute darf die Regie bewusst schweigen */
	public $storyDirectorSilentUntilMinute = 0;

	/** @var array<string,int|string|array|bool> Aktuelle MatchIdentity mit Stil, Rhythmus, Intensitaet, Emotion, Dominanz und Chaos */
	public $storyMatchIdentity = array();

	/** @var array<string,int|string|array> MatchIdentity-Gedaechtnis fuer DNA, Flow, Twists und spaetere Auswertung */
	public $storyMatchIdentityMemory = array();

	/** @var array<string,int> Letzte Minute je MatchIdentity-Kommentargruppe */
	public $storyMatchIdentityLastMinuteByGroup = array();

	/** @var array<string,int|string|array> Pipeline-Gedaechtnis fuer Prioritaet, Slots, Satzanfaenge und Wortwiederholungen */
	public $commentaryPipelineMemory = array();

	/** @var array<string,int> Letzte Minute je Pipeline-Cooldown-Gruppe */
	public $commentaryPipelineLastMinuteByGroup = array();

	/** @var array<string,int|string|array> Sprachstil-Gedaechtnis fuer Rhythmus, Synonyme und Kommentatoren-Ton */
	public $commentaryStyleMemory = array();

	/**
	 * Creates new match model with defaul values.
	 * 
	 * @param int $id match ID
	 * @param SimulationTeam $homeTeam home team.
	 * @param SimulationTeam $guestTeam guest team.
	 * @param int $minute current simulation minute (= how many minutes have been simulated so far + 1).
	 * @param SimulationPlayer $playerWithBall player who currently has the ball.
	 * @param SimulationPlayer $previousPlayerWithBall player who previously had the ball. Will be stored in order to identfy goal assists.
	 */
    public function __construct($id, $homeTeam, $guestTeam, $minute, $playerWithBall = null, $previousPlayerWithBall = null) {
    	$this->id = $id;
    	$this->homeTeam = $homeTeam;
    	$this->guestTeam = $guestTeam;
    	$this->minute = $minute;
    	$this->playerWithBall = $playerWithBall;
    	$this->previousPlayerWithBall = $previousPlayerWithBall;
    	
    	$this->isCompleted = FALSE;
    	$this->penaltyShootingEnabled = FALSE;
		$this->decisionType = '';
		$this->isPenaltyShootout = FALSE;
		$this->shootoutHomeGoals = 0;
		$this->shootoutGuestGoals = 0;
		$this->regularTimeEndMinute = 0;
		$this->extraTimeEndMinute = 0;
		$this->extraTimeStarted = FALSE;
		$this->firstHalfStoppageMinutes = 0;
		$this->extraFirstHalfStoppageMinutes = 0;
		$this->livePresentationEnabled = FALSE;
		$this->livePauseUntil = 0;
		$this->homeGoalsAfter90 = 0;
		$this->guestGoalsAfter90 = 0;
		$this->homeGoalsAfter120 = 0;
		$this->guestGoalsAfter120 = 0;
    	$this->isSoldOut = FALSE;
		$this->homeFieldStrengthBonus = null;
    	$this->tickerShotCounter = FALSE;
    	$this->tickerPassLongBall = FALSE;
		$this->tickerPreShotDuel = FALSE;
		$this->tickerPreShotDuelWon = FALSE;
		$this->tickerPreShotDuelOpponent = '';
		$this->tickerZoneSwitch = FALSE;
		$this->tickerBlockedShotCounter = FALSE;
		$this->tickerShotOnTarget = FALSE;
		$this->tickerShotInsideBox = FALSE;
		$this->tickerBigChance = FALSE;
		$this->tickerShotOutcome = '';
		$this->tickerFramePart = '';
		$this->tickerFinishType = '';
		$this->tickerGoalFlavor = '';
		$this->tickerShotDistanceM = 0;
		$this->tickerReboundActive = FALSE;
		$this->tickerReboundOrigin = '';
		$this->tickerReboundTeamId = 0;
		$this->tickerReboundMinute = 0;
		$this->tickerOwnGoalPlayer = null;
		$this->tickerAdvantageActive = FALSE;
		$this->tickerAdvantageTeamId = 0;
		$this->tickerAdvantageMinute = 0;
		$this->tickerAdvantagePendingRestart = FALSE;
		$this->lastTacticalChangeMinuteByTeam = array();
		$this->tacticalChangeCountByTeam = array();
		$this->lastAiCoachDecisionMinuteByTeam = array();
		$this->aiCoachPersonalityByTeam = array();
		$this->aiCoachSubstitutionCountByTeam = array();
		$this->tacticalObservationLastMinute = -20;
		$this->tacticalObservationCount = 0;
		$this->tacticalObservationCategoryCounts = array();
		$this->tacticalObservationChangeSnapshots = array();
		$this->tickerPassFlavor = '';
		$this->tickerDribbleCreatedSpace = FALSE;
		$this->tickerVarNoGoalDecision = '';
		$this->tickerVarGoalDecision = '';
		$this->tickerVarGoalReason = '';
		$this->varVisibleReviews = 0;
		$this->varConfirmedDecisions = 0;
		$this->varChangedDecisions = 0;
		$this->varReviewKinds = array();
		$this->varGoalReasons = array();
		$this->varGoalOverturns = 0;
		$this->varPenaltyAwardsAfterReview = 0;
		$this->varPenaltyOverturns = 0;
		$this->tickerGoalLineDecision = '';
		$this->goalLineVisibleDecisions = 0;
		$this->goalLineGoalDecisions = 0;
		$this->goalLineNoGoalDecisions = 0;
		$this->tickerPressingChainTeamId = 0;
		$this->tickerPressingChainMinute = 0;
		$this->tickerPressingChainEventSequence = 0;
		$this->tickerLastDefErrorPlayerId = 0;
		$this->tickerLastDefErrorTeamId = 0;
		$this->tickerLastDefErrorMinute = 0;
		$this->tickerLastDefErrorPlayer = null;
		$this->tickerGoalyRushSetPiece = FALSE;
		$this->tickerGoalyRushName = '';
		$this->tickerGoalyRushPendingGoal = FALSE;
		$this->tickerPenaltyFlavor = '';
		$this->tickerCardFlavor = '';
		$this->tickerFreeKickFlavor = '';
		$this->tickerFreeKickAssistGoal = FALSE;
		$this->tickerFreeKickAssistScorer = null;
		$this->tickerFreeKickTarget = null;
		$this->tickerFreeKickDefender = null;
		$this->tickerCornerOutcome = '';
		$this->tickerCornerTaker = null;
		$this->tickerCornerDefender = null;
		$this->tickerCornerGoalkeeper = null;
		$this->tickerSecondBallPending = FALSE;
		$this->tickerSecondBallOrigin = '';
		$this->tickerSecondBallPlayer = null;
		$this->tickerGoalyRushConcededGoal = FALSE;
		$this->tickerGoalyRushConcededDistanceM = 0;
		$this->tickerLateDeciderGoal = FALSE;
		$this->tickerLateDeciderMinute = 0;
		$this->endedByLateDeciderWhistle = FALSE;
		$this->stakesTitleRace = FALSE;
		$this->stakesPromotionRace = FALSE;
		$this->stakesRelegationRace = FALSE;
		$this->stakesSimultaneousMatchday = FALSE;

    	$this->weatherType = 'sunny';
    	$this->weatherTempC = 20;
    	$this->weatherWindKmh = 10;
    	$this->weatherSeasonPhase = 'summer';
    	$this->weatherLiveEventDone = 0;
    	$this->refereeProfile = null;
		$this->phase = 'early';
		$this->zone = 'MM';
		$this->previousZone = 'MM';
		$this->upsetBonusHome = 0;
		$this->upsetBonusGuest = 0;
		$this->paceShootBias = null;
		$this->standardEventSequence = 0;
		$this->standardAttackSequence = 0;
		$this->standardSceneSequence = 0;
		$this->standardCurrentAttackId = 0;
		$this->standardCurrentAttackTeamId = 0;
		$this->standardCurrentSceneId = 0;
		$this->standardCurrentAttackStartReason = '';
		$this->standardCurrentEvent = array();
		$this->standardAttackEvents = array();
		$this->standardEventHistory = array();
		$this->standardContextVariantUsage = array();
		$this->standardTeamMetrics = array();
		$this->standardMatchPlans = array();
		$this->standardLiveState = array();
		$this->standardCurrentPhase = 'ruhiger_spielaufbau';
		$this->standardPhaseLastMinute = -1;
		$this->tickerFlowPhase = 'controlled';
		$this->tickerFlowReason = 'slow_buildup';
		$this->tickerLastShotMinute = 0;
		$this->tickerLastMajorEventMinute = 0;
		$this->tickerLastQuietCommentMinute = -20;
		$this->tickerQuietCommentCount = 0;
		$this->tickerQuietPossessionCount = 0;
		$this->tickerLastPhaseCommentMinute = -20;
		$this->tickerPhaseCommentCount = 0;
		$this->tickerPhaseCommentLastByCategory = array();
		$this->tickerPhysicalityMoodPct = null;
		$this->tickerDisciplineMoodPct = null;
		$this->tickerTreatmentCount = 0;
		$this->tickerLastTreatmentMinute = -20;
		$this->tickerTreatmentCause = '';
		$this->tickerOneVsOne = FALSE;
		$this->commentaryRecentTemplateIds = array();
		$this->commentaryCooldownGroups = array();
		$this->tickerAmbientTypeCounts = array();
		$this->tickerAmbientLastMinute = array();
		$this->tickerAmbientRecentPlayerIds = array();
		$this->storyActionCount = 0;
		$this->storyRunTeamId = 0;
		$this->storyRunLength = 0;
		$this->storyLastMinute = 0;
		$this->storyLastMinuteByGroup = array();
		$this->storyDangerHome = 0;
		$this->storyDangerGuest = 0;
		$this->storyAttackId = 0;
		$this->storyAttackTeamId = 0;
		$this->storyAttackStartMinute = 0;
		$this->storyAttackLastMinute = 0;
		$this->storyAttackStep = 0;
		$this->storyAttackDanger = 0;
		$this->storyAttackActions = array();
		$this->storyMatchCharacter = '';
		$this->storyPlayerMemory = array();
		$this->storySceneId = 0;
		$this->storySceneTeamId = 0;
		$this->storySceneStartMinute = 0;
		$this->storySceneEndMinute = 0;
		$this->storySceneDanger = 0;
		$this->storySceneAttackType = 'build_up';
		$this->storySceneResult = 'open';
		$this->storySceneActions = array();
		$this->storyCurrentScene = array();
		$this->storySceneArchive = array();
		$this->storyLastGoalCause = array();
		$this->storySceneLastMinuteByGroup = array();
		$this->storyPressureTeamId = 0;
		$this->storyPressureLevel = 0;
		$this->storyControlHome = 50;
		$this->storyControlGuest = 50;
		$this->storyDuelMemory = array();
		$this->storyPlaystyleMemory = array();
		$this->storyPlaystyleLastMinuteByGroup = array();
		$this->storyTacticMemory = array();
		$this->storyTacticLastMinuteByGroup = array();
		$this->storyWeatherMemory = array();
		$this->storyWeatherLastMinuteByGroup = array();
		$this->storyMatchContext = array();
		$this->storyContextMemory = array();
		$this->storyContextLastMinuteByGroup = array();
		$this->storyNarrativeMemory = array();
		$this->storyNarrativeLastMinuteByGroup = array();
		$this->storyMentalityMemory = array();
		$this->storyMentalityLastMinuteByGroup = array();
		$this->storyLongTermNarrativeMemory = array();
		$this->storyLongTermNarrativeLastMinuteByGroup = array();
		$this->storyDirectorMemory = array();
		$this->storyDirectorLastMinuteByGroup = array();
		$this->storyDirectorEpisodeId = 0;
		$this->storyDirectorEpisodeType = 'opening';
		$this->storyDirectorDramaScore = 20;
		$this->storyDirectorSilentUntilMinute = 0;
		$this->storyMatchIdentity = array();
		$this->storyMatchIdentityMemory = array();
		$this->storyMatchIdentityLastMinuteByGroup = array();
		$this->commentaryPipelineMemory = array();
		$this->commentaryPipelineLastMinuteByGroup = array();
		$this->commentaryStyleMemory = array();
    }
    
    /**
     * @return SimulationPlayer player who currently has the ball.
     */
    public function getPlayerWithBall() {
    	return $this->playerWithBall;
    }
    
    /**
     * @return SimulationPlayer player who previously had the ball. Will be stored in order to identfy goal assists.
     */
    public function getPreviousPlayerWithBall() {
    	return $this->previousPlayerWithBall;
    }
    
    /**
     * @param SimulationPlayer $player player to set
     */
    public function setPreviousPlayerWithBall($player) {
    	$this->previousPlayerWithBall = $player;
    }
    
    /**
     * Sets the flag for current player with ball. Also increases statistics for ball contacts and moves existing player with ball
     * to previous player with ball.
     * 
     * @param SimulationPlayer $player player to set
     */
    public function setPlayerWithBall($player, $reason = 'unclassified_assignment') {
        $old=$this->playerWithBall;
        $oldId=$old instanceof SimulationPlayer?(int)$old->id:0;
        $newId=$player instanceof SimulationPlayer?(int)$player->id:0;
          PossessionPhaseService::assignment($this,$old,$player,$reason);
        if($oldId!==$newId && $reason!=='state_restore') {
            $trace=debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,2);
            $this->v21PendingBallTransitions[]=array('after_event_id'=>(int)$this->standardEventSequence,
                'minute'=>(int)$this->minute,'from_player_id'=>$oldId,'to_player_id'=>$newId,
                'from_team_id'=>$old instanceof SimulationPlayer?(int)$old->team->id:null,
                'to_team_id'=>$player instanceof SimulationPlayer?(int)$player->team->id:null,
                'zone'=>(string)$this->zone,'reason'=>(string)$reason,
                'caller'=>($trace[1]['class']??'').'::'.($trace[1]['function']??'unknown'),
                'caller_line'=>(int)($trace[0]['line']??0),
                'evidence'=>'actual_ball_assignment_not_necessarily_a_pass');
            if(count($this->v21PendingBallTransitions)>64) {
                array_shift($this->v21PendingBallTransitions);$this->v21DroppedBallTransitions++;
            }
        }
    	if (!($player instanceof SimulationPlayer)) {
    		$this->playerWithBall = null;
    		return;
    	}
    	if ($this->playerWithBall !== NULL && $this->playerWithBall->id !== $player->id) {
    		// ball contact belongs to the player who had the ball before
    		$this->playerWithBall->setBallContacts($this->playerWithBall->getBallContacts() + 1);
    		
    		$this->previousPlayerWithBall = $this->playerWithBall;
    	}
    	
    	$this->playerWithBall = $player;
    }
    
    /**
     * Unsets all object refrences in order to get destroyed by the garbage collector.
     */
    public function cleanReferences() {
    	$this->homeTeam->cleanReferences();
    	$this->guestTeam->cleanReferences();
    	
    	unset($this->homeTeam);
    	unset($this->guestTeam);
    	unset($this->playerWithBall);
    	unset($this->previousPlayerWithBall);
    }
    
}
?>
