<?php
require_once __DIR__ . '/services/MarketValuePresentationService.class.php';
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
 * Clear the template-folder for Twig 2.x,
 * because the Twig clearcache Function doesen´t exits anymore.
 *
 * You can use the function delDir for other directory deleting too.
 *
 * @author Rolf Joseph
 */
function delDir($dir){
	if(is_dir($dir)){
		$files=scandir($dir);
		foreach($files as$file){
			if($file!="."&&$file!=".."){
				$path = $dir."/".$file;
				if(@filetype($path)=="dir")delDir($path);
				else @unlink($path);}}
		@rmdir($dir);}}
define('TEMPLATE_SUBDIR_DEFAULT', 'default');
define('I18N_GLOBAL_NAME', 'i18n');
define('ENVIRONMENT_GLOBAL_NAME', 'env');
define('SKIN_GLOBAL_NAME', 'skin');
define('VIEWHANDLER_GLOBAL_NAME', 'viewHandler');
define('CACHE_FOLDER', BASE_FOLDER . '/cache/templates');

/**
 * Enables skin dependent HTML templating.
 *
 * The underlying engine is <a href='http://twig.sensiolabs.org'>Twig</a>.
 *
 * @author Ingo Hofmann
 */
class TemplateEngine {

	private const CACHE_GENERATION_FILE = BASE_FOLDER . '/cache/twig-generation';
	private $_environment;
	private $_skin;
	/** Resolved Twig cache folder for this request (primary, runtime fallback, or temp). */
	private $_twigResolvedCacheDir = null;
	private static ?string $generation = null;

	private static function cacheGeneration(): string {
		if (self::$generation===null) {
			$stored=@file_get_contents(self::CACHE_GENERATION_FILE,false,null,0,33);
			self::$generation=is_string($stored) && preg_match('/^[a-f0-9]{32}$/D',$stored) ? $stored : '';
		}
		return self::$generation;
	}

	private static function cacheRoots(): array {
		$roots=[CACHE_FOLDER,BASE_FOLDER.'/runtime/twig-cache'];
		$temp=rtrim((string)@sys_get_temp_dir(),'/\\');
		if ($temp!=='') $roots[]=$temp.DIRECTORY_SEPARATOR.'owspro_twig_'.md5(BASE_FOLDER);
		return $roots;
	}

	/**
	 * Finds a writable directory for compiled Twig templates (required on restrictive hosts).
	 * Order: canonical cache/templates, runtime/twig-cache, then system temp.
	 *
	 * @return string|false directory path or false to disable Twig file cache entirely
	 */
	private function _resolveWritableTwigCacheDir() {

		if ($this->_twigResolvedCacheDir !== null) {
			return $this->_twigResolvedCacheDir;
		}

		$generation=self::cacheGeneration();
		foreach (self::cacheRoots() as $root) {
			$dir=$generation===''?$root:$root.'/generation-'.$generation;
			if (!is_dir($dir)) {
				@mkdir($dir, 0775, true);
			}
			if (is_dir($dir) && is_writable($dir)) {
				$this->_twigResolvedCacheDir = $dir;
				return $this->_twigResolvedCacheDir;
			}
		}

		$this->_twigResolvedCacheDir = false;
		return false;
	}

	/**
	 * Initializes the underlying template engine.
	 */
	function __construct(WebSoccer $env, I18n $i18n, ?ViewHandler $viewHandler = null) {

		$this->_skin = $env->getSkin();

		$this->_initTwig(in_array($env->getPageId(), ['mitarbeiter', 'sponsor', 'fanshop', 'fan-ecosystem'], true) || in_array($env->getRequestParameter('page'), ['mitarbeiter', 'sponsor', 'fanshop', 'fan-ecosystem'], true));
		$this->_environment->addGlobal(I18N_GLOBAL_NAME, $i18n);
		$this->_environment->addGlobal(ENVIRONMENT_GLOBAL_NAME, $env);
		require_once BASE_FOLDER.'/classes/services/RmdTechnologyRegistry.class.php';
		$this->_environment->addGlobal('rmdTechnology',RmdTechnologyRegistry::technologyForPage(is_string($techPage = $env->getRequestParameter('page')) ? $techPage : null));
		$this->_environment->addGlobal(SKIN_GLOBAL_NAME, $this->_skin);
		$this->_environment->addGlobal(VIEWHANDLER_GLOBAL_NAME, $viewHandler);
		$this->_addMarketValueFormattingSupport();
	}

	/**
	 * Loads the specified template.
	 *
	 * @param string $templateName template name (NOT template file name, i.e. no file extension!).
	 * @return Twig_TemplateInterface template instance.
	 */
	public function loadTemplate($templateName) {
		return $this->_environment->loadTemplate($this->_skin->getTemplate($templateName));
	}

	/**
	 * Switches to a fresh cache without removing files needed by active requests.
	 */
	public function clearCache() {
		self::rotateCacheGeneration();
		$this->_twigResolvedCacheDir=null;
		$this->_environment->setCache($this->_resolveWritableTwigCacheDir());
	}

	public static function rotateCacheGeneration(): void {
		$previous=self::cacheGeneration();
		// Record retirement before publishing the replacement, even if the old
		// generation has not compiled a template in a long time.
		if ($previous!=='') {
			foreach (self::cacheRoots() as $root) {
				$old=$root.'/generation-'.$previous;
				if (is_dir($old) && !is_link($old)) @touch($old);
			}
		}
		$generation=bin2hex(random_bytes(16));
		$path=self::CACHE_GENERATION_FILE;
		$tmp=$path.'.'.$generation.'.tmp';
		try {
			if (@file_put_contents($tmp,$generation)!==strlen($generation) || !@rename($tmp,$path)) {
				throw new RuntimeException('Die neue Vorlagen-Cache-Version konnte nicht gespeichert werden.');
			}
			self::$generation=$generation;
		} finally {
			if (is_file($tmp)) @unlink($tmp);
		}
	}

	public static function pruneCacheGenerations(): void {
		$current=self::cacheGeneration();
		if ($current==='') return;
		$cutoff=time()-86400;
		$legacyRetiredAt=(int)@filemtime(self::CACHE_GENERATION_FILE);
		$deadline=microtime(true)+0.4;
		foreach (self::cacheRoots() as $root) {
			if (!is_dir($root) || !is_readable($root) || is_link($root)) continue;
			foreach (new FilesystemIterator($root,FilesystemIterator::SKIP_DOTS) as $directory) {
				$name=$directory->getFilename();
				if (!$directory->isDir() || !$directory->isReadable() || $directory->isLink() || $name==='generation-'.$current
					|| !preg_match('/^(generation-[a-f0-9]{32}|[a-f0-9]{2})$/D',$name)
					|| (strlen($name)===2 && $legacyRetiredAt>$cutoff)
					|| $directory->getMTime()>$cutoff) continue;
				$entries=new RecursiveIteratorIterator(
					new RecursiveDirectoryIterator($directory->getPathname(),FilesystemIterator::SKIP_DOTS),
					RecursiveIteratorIterator::CHILD_FIRST);
				foreach ($entries as $entry) {
					if (microtime(true)>=$deadline) return;
					if ($entry->isDir() && !$entry->isLink()) @rmdir($entry->getPathname());
					elseif ($entry->isFile() && !$entry->isLink() && $entry->getExtension()==='php') @unlink($entry->getPathname());
				}
				@rmdir($directory->getPathname());
			}
		}
	}

	/**
	 * Provides the internal Twig environment in order to register extensions, etc.
	 *
	 * @return Twig_Environment Twig environment instance.
	 * @since 5.0.0
	 */
	public function getEnvironment() {
		return $this->_environment;
	}

	private function _initTwig(bool $reload) {

		Twig_Autoloader::register();

		// file loader
		$loader = new class(TEMPLATES_FOLDER . '/' . TEMPLATE_SUBDIR_DEFAULT) extends \Twig\Loader\FilesystemLoader {
			public function getCacheKey($name) {
				$key = parent::getCacheKey($name);
				if (in_array($name,['blocks/staff-center.twig','views/formation.twig'],true)) return $key . ':rmd-youth-delegation-221a';
				if (in_array($name, ['blocks/squad-overview-body.twig','blocks/team-squad-hub.twig',
					'blocks/team-youth-squad-hub.twig','blocks/team-profile-hero.twig','blocks/team-profile-player-row.twig',
					'blocks/team-profile-youth-player-row.twig','blocks/myteam-roster-table.twig','blocks/myteam-player-card.twig','macros/playerlists.twig',
					'macros/match_pitch_report.twig','views/player-details.twig','views/team-details.twig',
					'views/squad-offer.twig','views/youth_team_v2.twig','views/formation_base.twig'],true)) return $key . ':rmd-rating-display-32';
				if (in_array($name, [
					'blocks/contract-dossier.twig', 'blocks/message-details.twig', 'blocks/myteam-outgoing-loans.twig', 'blocks/myteam-player-card.twig',
					'blocks/myteam-roster-table.twig', 'blocks/nationalteam_dashboard_sidebar.twig', 'blocks/player-auction-card.twig', 'blocks/team-profile-player-row.twig',
					'blocks/team-profile-youth-player-row.twig', 'blocks/transfer-center-offer-card.twig', 'blocks/transfer-signing.twig', 'blocks/transfers-feed-list.twig',
					'blocks/transfermarket-player-card.twig', 'views/freeclubs.twig', 'views/national-cup.twig', 'views/nationalmatches.twig',
					'views/player-auction-detail.twig', 'views/friendly_matches.twig', 'views/youth_camp.twig', 'views/player-details.twig',
					'blocks/player_profile_card_v3.twig', 'views/youth_team.twig', 'views/youth_marketplace.twig', 'views/match_live_changes.twig',
					'views/squad-offer.twig', 'blocks/team-profile-hero.twig', 'views/scouting-regions.twig', 'views/youth_team_v2.twig',
					'views/managerworld.twig', 'blocks/squad-overview-body.twig', 'views/transfer-negotiation.twig',
					'views/club-news-details.twig', 'views/media-center-detail.twig'
				], true)) return $key . ':rmd-decimal-display-31';
				if (in_array($name, ['views/help-center-shell.twig','views/support-tickets.twig','views/support-ticket-create.twig','views/support-ticket-detail.twig','views/login.twig','views/register-form.twig','public-auth-fragment.twig'], true)) return $key . ':rmd-help-center-21';
				if (in_array($name, ['layout.twig', 'navigationbar.twig'], true)) {
					return $key . ':rmd-technology-11';
				}
				if (in_array($name, ['views/transfer-negotiation.twig', 'views/transfer-completed.twig', 'views/transferoffers.twig', 'blocks/transfer-center-offer-card.twig', 'blocks/negotiation-documents.twig', 'blocks/negotiation-forecast.twig', 'blocks/negotiation-draft-preview.twig', 'blocks/negotiation-version-comparison.twig', 'negotiation-pad-layout.twig'], true)) {
					return $key . ':rmd-signing-day-200';
				}
				if (in_array($name,['views/league-news-edit.twig','views/league-news-details.twig','views/home.twig'],true)) return $key . ':matchday-editorial-203';
				if ($name === 'views/media-center.twig') return $key . ':royal-media-21';
				if (in_array($name, ['views/media-center-stream.twig','views/home.twig','blocks/rmd_home_center.twig','blocks/club-center-areas.twig'], true)) return $key . ':royal-media-20';
				if ($name === 'views/club-world-ranking.twig') return $key . ':rmd-league-rankings-10';
				if ($name === 'views/team-details.twig') return $key . ':rmd-team-exchange-2';
				if ($name === 'views/stockmarket.twig' || str_starts_with($name,'blocks/stockmarket_')) return $key . ':rmd-stockmarket-202';
				if ($name === 'blocks/managerphone-widget.twig') return $key . ':fmpad-negotiation-home-303';
				if ($name === 'views/awards-center.twig' || $name === 'award-portal-base.twig' || str_starts_with($name,'blocks/award_')) return $key . ':rmd-awards-portal-profile-341';
				if (in_array($name, ['views/halloffame.twig', 'views/home.twig', 'views/player-details.twig', 'blocks/award_ceremonies.twig'], true)) {
					return $key . ':rmd-awards-history-profile-341';
				}
				if (in_array($name, ['views/team-center.twig', 'views/sport-court.twig'], true)) {
					return $key . ':rmd-team-workflows-3';
				}
				return $key;
			}
		};

		$skinSubDir = $this->_skin->getTemplatesSubDirectory();
		if (strlen($skinSubDir) && $skinSubDir != TEMPLATE_SUBDIR_DEFAULT) {
			$loader->prependPath(TEMPLATES_FOLDER .'/'. $skinSubDir);
		}

		// environment config (cache must be writable — some hosts break canonical cache/templates)
		$cacheDir = $this->_resolveWritableTwigCacheDir();
		$twigConfig = array();
		if ($cacheDir !== false) {
			$twigConfig['cache'] = $cacheDir;
		} else {
			$twigConfig['cache'] = false;
		}
		if (DEBUG || $reload) {
			$twigConfig['auto_reload'] = TRUE;
		}
		if (DEBUG) {
			$twigConfig['strict_variables'] = TRUE;
		}

		// init
		$this->_environment = new \Twig\Environment($loader, $twigConfig);
	}

	private function _addSettingsSupport() {
		$function = new \Twig\TwigFunction(CONFIG_FUNCTION_NAME, function ($key) {
			global $i18n;
			return getMessage($key);
		});
		$this->_environment->addFunction($function);
	}

	private function _addMarketValueFormattingSupport() {
        $this->_environment->addFilter(new \Twig\TwigFilter('position_strengths',[self::class,'positionStrengths']));
        $this->_environment->addFilter(new \Twig\TwigFilter('strength',[self::class,'formatStrength']));
        $this->_environment->addFunction(new \Twig\TwigFunction('player_display_name',
            [ExternalPlayerIdentityService::class,'displayName']));
        $this->_environment->addFunction(new \Twig\TwigFunction('player_nationality_flags',[PlayerNationalityService::class,'flags']));
        $this->_environment->addFunction(new \Twig\TwigFunction('youth_potential_stars',[YouthSquadHubService::class,'potentialStars']));
        $this->_environment->addFilter(new \Twig\TwigFilter('strength_delta',[self::class,'formatStrengthChange']));
		$function = new \Twig\TwigFunction('format_market_value', function ($value, $currency = null, $thousandsSeparator = '.') {
			return MarketValuePresentationService::format($value, $currency, $thousandsSeparator);
		});
		$this->_environment->addFunction($function);
	}

    public static function positionStrengths(array $row): array {
        return PlayerRatingService::ratingsForPositions($row,['T','LV','IV','RV','DM','LM','ZM','OM','RM','LS','MS','RS']);
    }

    public static function formatStrength($value): string {
        return PlayerRatingService::format(is_numeric($value) && (float)$value>0?(float)$value:null);
    }

    public static function formatStrengthChange($value): string {
        return PlayerRatingService::formatChange(is_numeric($value)?(float)$value:null);
    }

}
class Twig_Autoloader{
	static function register(){spl_autoload_register([__CLASS__,'autoload'],true);}
	static function autoload($class){
		if(0!==strpos($class,'Twig')){return;}
		require(BASE_FOLDER.'/lib/Twig/'.str_replace(['Twig\\','\\',"\0"],['','/',''],$class).'.php');}}
?>
