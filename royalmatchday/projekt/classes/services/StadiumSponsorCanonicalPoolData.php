<?php

final class StadiumSponsorCanonicalPoolData {

	private static $countries = array(
		'DE' => array(
			'name' => 'Deutschland',
			'leagues' => array('1_Bundesliga' => 1, '2_Bundesliga' => 2, '3_Liga' => 3),
			'brands' => array(
				'adidas', 'Allianz', 'Audi', 'Bayer', 'BASF', 'Bitburger', 'Bosch', 'Commerzbank', 'Continental', 'Deutsche Bahn',
				'Deutsche Telekom', 'DHL', 'E.ON', 'Evonik', 'Henkel', 'Lufthansa', 'Mercedes-Benz', 'Puma', 'REWE', 'SAP', 'Siemens', 'TUI',
				'Volkswagen', 'Vodafone', 'Würth', 'Rheinwerk Energie', 'Nordstern Versicherung', 'HanseMobil', 'Bergmann Technik', 'Elbtor Logistik',
				'Schwarzwald Getränke', 'Mainblick Bank', 'Ruhrstahl Systems', 'Isar Digital', 'Weser Bau', 'Alpenkraft', 'Kronen Reisen',
				'Havel Telecom', 'Eichenwald Möbel', 'Neckar Motors', 'Spree Medien', 'Taunus Finance', 'Rheinland Solar', 'Hanseatic Foods',
				'Bavaria Cloud', 'Westfalen Werkzeuge', 'Sachsen Elektronik', 'Donau Versicherung', 'Mittelrhein Pharma', 'Nordlicht Mobility'
			)
		),
		'GB' => array(
			'name' => 'England',
			'leagues' => array('Premier_League' => 1, 'Championship' => 2),
			'brands' => array(
				'Barclays', 'BT', 'Castore', 'EE', 'Etihad Airways', 'Experian', 'HSBC', 'INEOS', 'Jaguar', 'Land Rover', 'Marks & Spencer',
				'NatWest', 'O2', 'Revolut', 'Rolls-Royce', "Sainsbury's", 'Sky', 'Standard Chartered', 'Tesco', 'Unilever', 'Virgin Atlantic',
				'Vodafone', 'Waitrose', 'Wise', 'Yorkshire Tea', 'Crownbridge Bank', 'Albion Telecom', 'Thames Energy', 'Northgate Motors',
				'Redwood Insurance', 'Britannia Foods', 'Kingsley Finance', 'Union Rail', 'Harbour Logistics', 'Sterling Digital', 'Westmoor Energy',
				'Camden Coffee', 'Oakshire Homes', 'BlueLion Tech', 'Riverstone Bank', 'Yorkshire Mobility', 'Regent Airways', 'Beacon Insurance',
				'Cotswold Foods', 'London Peak Media', 'Midlands Engineering', 'Royal Harbour Hotels', 'Silverstone Telecom', 'Greenwich Capital', 'Windsor Retail'
			)
		),
		'FR' => array(
			'name' => 'Frankreich',
			'leagues' => array('Ligue_1' => 1, 'Ligue_2' => 2),
			'brands' => array(
				'Accor', 'Air France', 'AXA', 'BNP Paribas', 'Bouygues', 'Carrefour', 'Crédit Agricole', 'Danone', 'Decathlon', 'EDF',
				'Engie', 'Lacoste', "L'Oréal", 'Louis Vuitton', 'Orange', 'Peugeot', 'Renault', 'Saint-Gobain', 'Société Générale', 'TotalEnergies',
				'Veolia', 'Vinci', 'Canal+', 'Bolloré', 'Pernod Ricard', 'Paris Global Telecom', 'Hexagone Banque', 'Lumière Énergie',
				'Riviera Hotels', 'Alpine Motors France', 'Loire Assurances', 'Marseille Logistique', 'BleuTech', 'Provence Foods', 'Étoile Finance',
				'Bordeaux Digital', 'Normandie Mobilité', 'Lyon Industrie', 'Azur Voyages', 'Seine Media', 'Montclair Energie', 'BelleFrance Retail',
				'Rhône Pharma', "Côte d'Or Café", 'Versailles Capital', 'Bretagne Marine', 'Alsace Systems', 'Montpellier Solar', 'Garonne Assurances', 'Champagne Mobility'
			)
		),
		'IT' => array(
			'name' => 'Italien',
			'leagues' => array('Serie_A' => 1, 'Serie_B' => 2),
			'brands' => array(
				'Armani', 'Banca Mediolanum', 'Barilla', 'Brembo', 'Campari', 'Enel', 'Eni', 'Ferrari', 'Ferrovie dello Stato', 'FIAT',
				'Generali', 'Intesa Sanpaolo', 'Lavazza', 'Leonardo', 'Pirelli', 'Poste Italiane', 'Prada', 'TIM', 'UniCredit', 'Versace',
				'Webuild', 'Iveco', 'Dolce & Gabbana', 'Trenitalia', 'MSC', 'Roma Energia', 'Milano Finance', 'Torino Motors', 'Venezia Logistics',
				'Toscana Foods', 'Napoli Pizza Trade', 'Lombardia Tech', 'Sicilia Hotels', 'Adriatica Assicurazioni', 'Verona Digital',
				'Emilia Mobility', 'Firenze Moda', 'Genova Marine', 'Dolomiti Energia', 'ItaliaNova Telecom', 'Piedmont Bank', 'Mediterranea Foods',
				'Bologna Systems', 'Sardegna Travel', 'Umbria Pharma', 'Riviera Italiana', 'Tricolore Finance', 'Lazio Solar', 'Veneto Industrie', 'Azzurra Retail'
			)
		),
		'NL' => array(
			'name' => 'Niederlande',
			'leagues' => array('Eredivisie' => 1),
			'brands' => array(
				'ABN AMRO', 'Aegon', 'AkzoNobel', 'ASML', 'Booking.com', 'Bunq', 'Coolblue', 'Damen', 'DSM', 'Heineken', 'ING', 'KLM',
				'NN Group', 'NXP', 'Philips', 'PostNL', 'Rabobank', 'Randstad', 'Rituals', 'Shell', 'Signify', 'TomTom', 'Vanderlande',
				'Vattenfall Nederland', 'bol', 'Oranje Bank', 'Delta Mobility', 'Amsterdam Digital', 'Rotterdam Logistics', 'Tulip Foods',
				'NorthSea Energy', 'Holland Telecom', 'Windmill Finance', 'Utrecht Systems', 'Brabant Motors', 'Flevo Solar', 'Maas Insurance',
				'Dutch Harbor Group', 'Canal Tech', 'Royal Orange Hotels', 'Zeeland Marine', 'Eindhoven Electronics', 'Gouda Foods',
				'Veluwe Travel', 'Randstad Mobility', 'Frisia Energy', 'BlueDike Bank', 'Lowlands Retail', 'Haarlem Media', 'Tulip Cloud'
			)
		),
		'PT' => array(
			'name' => 'Portugal',
			'leagues' => array('Liga_Portugal' => 1),
			'brands' => array(
				'Banco BPI', 'Banco Santander Totta', 'Bial', 'Brisa', 'Delta Cafés', 'EDP', 'Fidelidade', 'Galp', 'Jerónimo Martins',
				'Millennium bcp', 'MEO', 'NOS', 'Novo Banco', 'Parfois', 'Pingo Doce', 'Porto Editora', 'REN', 'Sagres', 'Super Bock',
				'TAP Air Portugal', 'The Navigator Company', 'Tranquilidade', 'Vila Galé', 'Sonae', 'Continente', 'Lisboa Energia',
				'Porto Finance', 'Atlântico Telecom', 'Douro Seguros', 'Algarve Hotels', 'Lusitania Foods', 'Tejo Logistics', 'Madeira Travel',
				'Coimbra Digital', 'Minho Motors', 'Estrela Energia', 'Ribatejo Industria', 'Fado Media', 'Navegador Bank', 'Azulejo Retail',
				'Portucale Pharma', 'Sintra Systems', 'Braga Mobility', 'Aveiro Marine', 'Lagos Solar', 'Beira Foods', 'Lisbon Cloud',
				'Porto Atlantic Hotels', 'Vinho Verde Trade', 'Lusitano Finance'
			)
		),
		'ES' => array(
			'name' => 'Spanien',
			'leagues' => array('La_Liga' => 1, 'Segunda_Division' => 2),
			'brands' => array(
				'Amadeus', 'Banco Santander', 'BBVA', 'CaixaBank', 'Cepsa', 'Cruzcampo', 'Estrella Galicia', 'Iberdrola', 'Iberia', 'Inditex',
				'Mahou', 'MAPFRE', 'Meliá', 'Movistar', 'Naturgy', 'NH Hotels', 'Repsol', 'SEAT', 'Telefónica', 'Tendam', 'Turkish Airlines',
				'Vueling', 'Zara', 'Cabify', 'Mango', 'SolMar Energía', 'IberiaNova Telecom', 'Costa Azul Hotels', 'Madridia Bank',
				'Valencia Motors', 'Sierra Seguros', 'LuzSolar', 'Hispania Foods', 'Marbella Travel', 'Ebro Logistics', 'Cataluna Digital',
				'Andaluz Bebidas', 'Castilla Finance', 'CostaTech', 'Levante Mobility', 'Gran Via Retail', 'Mediterráneo Seguros',
				'Sevilla Systems', 'Bilbao Industrial', 'Sol Dorado', 'Alhambra Hotels', 'Rioja Foods', 'Iberica Pharma', 'Mallorca Air', 'Asturia Energy'
			)
		)
	);

	private static $values = array(
		1 => array(
			'ads' => array('capacity' => array(17500,20000,22500,25000,27500,15000), 'once_min' => array(41500,45500,49500,53500,57499,61500,37500), 'once_max' => array(83000,91000,99000,107000,114999,123000,75000), 'season_min' => array(115500,126000,136500,147000,157500,168000,178500,105000), 'season_max' => array(202125,220500,238875,257250,275625,294000,312375,183750)),
			'naming' => array('capacity' => array(28000,31000,34000,37000,40000,25000), 'once_min' => array(290500,318500,346500,374500,402499,430500,262500), 'once_max' => array(581000,637000,693000,749000,804999,861000,525000), 'season_min' => array(1312000,1424000,1536000,1648000,1760000,1872000,1984000,1200000), 'season_max' => array(2755200,2990400,3225600,3460800,3696000,3931200,4166400,2520000))
		),
		2 => array(
			'ads' => array('capacity' => array(10500,13000,15500,18000,20500,8000), 'once_min' => array(16600,18200,19800,21400,23000,24600,15000), 'once_max' => array(33200,36400,39600,42800,46000,49200,30000), 'season_min' => array(53900,58800,63699,68600,73500,78400,83300,49000), 'season_max' => array(94325,102900,111474,120050,128625,137200,145775,85750)),
			'naming' => array('capacity' => array(15000,18000,21000,24000,27000,12000), 'once_min' => array(99600,109200,118800,128400,138000,147600,90000), 'once_max' => array(199200,218400,237600,256800,276000,295200,180000), 'season_min' => array(410000,445000,480000,515000,550000,585000,620000,375000), 'season_max' => array(861000,934500,1008000,1081500,1155000,1228500,1302000,787500))
		),
		3 => array(
			'ads' => array('capacity' => array(5500,8000,10500,13000,15500,3000), 'once_min' => array(6640,7280,7920,8560,9200,9840,6000), 'once_max' => array(13280,14560,15840,17120,18400,19680,12000), 'season_min' => array(23100,25200,27299,29400,31500,33600,35700,21000), 'season_max' => array(40425,44100,47774,51450,55125,58800,62475,36750)),
			'naming' => array('capacity' => array(8000,11000,14000,17000,20000,5000), 'once_min' => array(41500,45500,49500,53500,57499,61500,37500), 'once_max' => array(83000,91000,99000,107000,114999,123000,75000), 'season_min' => array(147600,160200,172800,185400,198000,210600,223200,135000), 'season_max' => array(309960,336420,362880,389340,415800,442260,468720,283500))
		)
	);

	public static function rows() {
		$rows = array();
		foreach (self::$countries as $countryCode => $country) {
			foreach ($country['leagues'] as $leagueName => $leagueLevel) {
				foreach (array('ads', 'naming') as $sponsorType) {
					$values = self::$values[$leagueLevel][$sponsorType];
					foreach ($country['brands'] as $index => $brand) {
						$number = $index + 1;
						$namingPattern = '';
						if ($sponsorType === 'naming') {
							$suffixes = array('Stadion', 'Park', 'Stadium', 'Arena');
							$namingPattern = $brand . ' ' . $suffixes[$index % 4];
						}
						$rows[] = array(
							'source_key' => sprintf('v1300|%s|%s|%s|%02d', $countryCode, $leagueName, $sponsorType, $number),
							'country_code' => $countryCode,
							'country_name' => $country['name'],
							'league_name' => $leagueName,
							'league_level' => $leagueLevel,
							'source_status' => $number <= 25 ? 'real' : 'fictional',
							'sponsor_type' => $sponsorType,
							'name' => $brand,
							'logo' => '',
							'naming_pattern' => $namingPattern,
							'min_capacity' => $values['capacity'][$index % 6],
							'value_min' => $values['once_min'][$index % 7],
							'value_max' => $values['once_max'][$index % 7],
							'per_home_match_min' => $values['season_min'][$index % 8],
							'per_home_match_max' => $values['season_max'][$index % 8],
							'min_duration_matches' => $sponsorType === 'naming' ? 2 : 1,
							'max_duration_matches' => $sponsorType === 'naming' ? 6 : 3,
							'active' => 1
						);
					}
				}
			}
		}
		return $rows;
	}
}
