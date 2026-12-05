	/**
 * Resuelve una canción siguiendo este orden:
 *
 * 1. Newgrounds
 * 2. Neo PS / DB
 * 3. Custom Music Libraries mediante ids.json
 *
 * Newgrounds solamente permite continuar si responde
 * HTTP 403 o 404.
 */
public function resolveMusicURL($musicID) {

    $musicID = trim((string)$musicID);

    if($musicID === '') {
        return false;
    }


    /*
     * ============================================================
     * 1. NEWGROUNDS
     * ============================================================
     *
     * Comprobamos primero la página de audio.
     *
     * Si responde 2xx -> usamos Newgrounds.
     * Si responde 403/404 -> continuamos.
     * Si responde otro error -> no asumimos que la canción
     * no existe.
     */

    $newgroundsURL =
        'https://www.newgrounds.com/audio/listen/' .
        rawurlencode($musicID);

    $ch = curl_init($newgroundsURL);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_USERAGENT =>
            'Mozilla/5.0 (Neo PS Music Resolver)',
        CURLOPT_HTTPHEADER => [
            'Accept: text/html,application/xhtml+xml'
        ]
    ]);

    curl_exec($ch);

    $newgroundsHTTP =
        (int)curl_getinfo(
            $ch,
            CURLINFO_HTTP_CODE
        );

    curl_close($ch);


    /*
     * Newgrounds existe.
     *
     * Aceptamos cualquier respuesta 2xx.
     */
    if(
        $newgroundsHTTP >= 200 &&
        $newgroundsHTTP < 300
    ) {
        return $newgroundsURL;
    }


    /*
     * Solamente 403 y 404 permiten continuar.
     */
    if(
        $newgroundsHTTP !== 403 &&
        $newgroundsHTTP !== 404
    ) {
        return false;
    }


    /*
     * ============================================================
     * 2. NEO PS / BASE DE DATOS
     * ============================================================
     */

    $dbURL = '';

    try {

        $dbURL = $this->getSongInfo(
            $musicID,
            'download'
        );

        if(is_string($dbURL)) {
            $dbURL = trim(urldecode($dbURL));
        } else {
            $dbURL = '';
        }

    } catch(Exception $e) {

        $dbURL = '';
    }


    if($dbURL !== '') {
        return $dbURL;
    }


    /*
     * ============================================================
     * 3. CUSTOM MUSIC LIBRARIES
     * ============================================================
     *
     * Aquí NO ponemos URLs de Geometry Dash, Song File Hub,
     * etc.
     *
     * getLibrarySongInfo() consulta:
     *
     * ids.json
     *      ↓
     * server
     *      ↓
     * $customLibrary
     *      ↓
     * servidor correspondiente
     */

    $song = $this->getLibrarySongInfo(
        $musicID,
        'music'
    );


    if(
        is_array($song) &&
        isset($song['download'])
    ) {

        $libraryURL =
            trim(
                urldecode(
                    (string)$song['download']
                )
            );

        if($libraryURL !== '') {
            return $libraryURL;
        }
    }


    /*
     * No se encontró en ningún origen.
     */
    return false;
}

public function getTotalAudioFilesize($songIDs, $sfxIDs) {
		require __DIR__ . "/connection.php";
		
		$query = $db->prepare("SELECT
			(SELECT COALESCE(SUM(size), 0) FROM songs WHERE ID IN (" . implode(",", array_fill(0, count($songIDs), "?")) . ")) AS songs,
			(SELECT COALESCE(SUM(size), 0) FROM sfxs WHERE ID IN (" . implode(",", array_fill(0, count($sfxIDs), "?")) . ")) AS sfxs
		");
		$query->execute(array_merge($songIDs, $sfxIDs));
		$sizes = $query->fetch(PDO::FETCH_ASSOC);
		
		return (int)($sizes["songs"] * 1_048_576) + $sizes["sfxs"];
	}

public function updateLibraries($token, $expires, $mainServerTime, $type = 0) {
	require __DIR__ . "/../../config/dashboard.php";

$servers = [];
$types = ['sfx', 'music'];
foreach($customLibrary AS $library) {

    if(
        ($types[$type] == 'sfx' && isset($library[3]) && $library[3] === 1) ||
        ($types[$type] == 'music' && isset($library[3]) && $library[3] === 0)
    ) {
        continue;
    }

    if($library[2] !== null) {
$servers['s'.$library[0]] = [
    'url' => rtrim($library[2], '/'),
    'mode' => $library[4] ?? 'standard'
];
    }
}

	$updatedLib = false;

	foreach($servers AS $key => &$server) {
$serverURL = $server['url'];
$serverMode = $server['mode'];

if($serverMode === 'handler' && $type == 1) {

    $handlerURL = $serverURL . '/music/handler.php';

    $versionUrl = $handlerURL . '?' . http_build_query([
        'request' => 'gdps.txt',
        'token' => $token,
        'expires' => $expires
    ]);

    $dataUrl = $handlerURL . '?' . http_build_query([
        'request' => 'gdps.dat',
        'token' => $token,
        'expires' => $expires
    ]);

} else {

    if($type == 1) {

        $versionUrl = $serverURL .
            '/music/musiclibrary_version_02.txt';

        $dataUrl = $serverURL .
            '/music/musiclibrary_02.dat';

    } else {

        $versionUrl = $serverURL .
            '/sfx/sfxlibrary_version.txt';

        $dataUrl = $serverURL .
            '/sfx/sfxlibrary.dat';
    }

    $versionUrl .= '?' . http_build_query([
        'token' => $token,
        'expires' => $expires
    ]);

    $dataUrl .= '?' . http_build_query([
        'token' => $token,
        'expires' => $expires
    ]);
}

		/*
		 * Leer versión anterior.
		 */
		if(
			file_exists(
				__DIR__ .
				'/../../' .
				$types[$type] .
				'/' .
				$versionFile
			)
		) {

			$oldVersion = explode(
				', ',
				file_get_contents(
					__DIR__ .
					'/../../' .
					$types[$type] .
					'/' .
					$versionFile
				)
			);

		} else {

			$oldVersion = [0, 0];
		}

		/*
		 * Descargar como máximo una vez cada 10 minutos.
		 */
		if(
			isset($oldVersion[1]) &&
			(int)$oldVersion[1] + 600 > time()
		) {
			continue;
		}

		/*
		 * Consultar versión remota.
		 */
		$curl = curl_init(
			$versionUrl .
			'?token=' .
			urlencode($token) .
			'&expires=' .
			urlencode($expires)
		);

		curl_setopt_array($curl, [
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_RETURNTRANSFER => 1,
			CURLOPT_FOLLOWLOCATION => 1,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT => 30
		]);

		$versionResponse = curl_exec($curl);
		$curlStatus = curl_getinfo($curl, CURLINFO_HTTP_CODE);

		curl_close($curl);

		if($versionResponse === false || $curlStatus < 200 || $curlStatus >= 400) {
			continue;
		}

		$newVersion = (int)trim($versionResponse);

		/*
		 * Solo descargar si existe una versión nueva.
		 */
		if($newVersion > (int)$oldVersion[0]) {

			/*
			 * Guardamos:
			 *
			 * VERSION, TIMESTAMP
			 */
			file_put_contents(
				__DIR__ .
				'/../../' .
				$types[$type] .
				'/' .
				$versionFile,
				$newVersion . ', ' . time()
			);

			/*
			 * Descargar DAT.
			 */
			$download = curl_init(
				$dataUrl .
				'?token=' .
				urlencode($token) .
				'&expires=' .
				urlencode($expires) .
				'&dashboard=1'
			);

			curl_setopt_array($download, [
				CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
				CURLOPT_RETURNTRANSFER => 1,
				CURLOPT_FOLLOWLOCATION => 1,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT => 60
			]);

			$dat = curl_exec($download);

			$resultStatus = curl_getinfo(
				$download,
				CURLINFO_HTTP_CODE
			);

			curl_close($download);

			if(
				$dat !== false &&
				$resultStatus == 200 &&
				!empty($dat)
			) {

				file_put_contents(
					__DIR__ .
					'/../../' .
					$types[$type] .
					'/' .
					$dataFile,
					$dat
				);

				$updatedLib = true;
			}
		}
	}

	/*
	 * Versión de la Music Library generada por Neo PS.
	 *
	 * Esto NO sustituye la versión original de Geometry Dash.
	 *
	 * gdps.txt = versión/fecha de nuestra librería generada.
	 */
	$gdpsVersionFile =
		__DIR__ .
		'/../../' .
		$types[$type] .
		'/gdps.txt';

	if(file_exists($gdpsVersionFile)) {

		$oldVersion = file_get_contents(
			$gdpsVersionFile
		);

	} else {

		$oldVersion = 0;

		file_put_contents(
			$gdpsVersionFile,
			$mainServerTime
		);
	}

	/*
	 * Regenerar si:
	 *
	 * - cambió la versión de Neo PS
	 * - se descargó una librería externa nueva
	 */
	if(
		(int)$oldVersion < (int)$mainServerTime ||
		$updatedLib
	) {

		$this->generateDATFile(
			$mainServerTime,
			$type
		);
	}
}
	
	



public function generateDATFile($mainServerTime, $type = 0) {

	error_reporting(E_ALL);
	ini_set('display_errors', 1);

	require __DIR__ . "/connection.php";
	require __DIR__ . "/exploitPatch.php";
	require __DIR__ . "/../../config/dashboard.php";

	$library = $servers = $serverIDs = $serverTypes = [];

	if(!isset($customLibrary)) {
		$customLibrary = [
			[1, 'Geometry Dash', 'https://geometrydashfiles.b-cdn.net', 2],
			[3, $gdps, null, 2]
		];
	}

	$types = ['sfx', 'music'];

	foreach($customLibrary AS $customLib) {

		if($customLib[2] !== null) {
			$servers['s'.$customLib[0]] = $customLib[0];
		}

		$serverIDs[$customLib[2]] = $customLib[0];

		if($types[$type] == 'sfx') {

			$library['folders'][($customLib[0] + 1)] = [
				'name' => ExploitPatch::escapedat($customLib[1]),
				'type' => 1,
				'parent' => 1
			];

		} else {

			$library['tags'][$customLib[0]] = [
				'ID' => $customLib[0],
				'name' => ExploitPatch::escapedat($customLib[1]),
			];
		}
	}

	/*
	 * Cargar IDs existentes.
	 */
	if(
		file_exists(
			__DIR__ .
			'/../../' .
			$types[$type] .
			'/ids.json'
		)
	) {

		$idsConverter = json_decode(
			file_get_contents(
				__DIR__ .
				'/../../' .
				$types[$type] .
				'/ids.json'
			),
			true
		);

	} else {

		$idsConverter = [
			'count' => (
				$type == 0
				? count($customLibrary) + 2
				: 8000000
			),
			'IDs' => [],
			'originalIDs' => []
		];
	}

	/*
	 * SFX exclusions.
	 */
	if(
		file_exists(
			__DIR__ .
			'/../../config/skipSFXIDs.json'
		)
	) {

		$skipSFXIDs = json_decode(
			file_get_contents(
				__DIR__ .
				'/../../config/skipSFXIDs.json'
			),
			true
		);

	} else {

		$skipSFXIDs = [];
	}

	/*
	 * Procesar librerías externas.
	 */
	foreach($servers AS $key => $server) {

		/*
		 * IMPORTANTE:
		 *
		 * Geometry Dash Music Library:
		 *
		 * s1.dat
		 *      ↓
		 * musiclibrary_02.dat
		 *
		 * SFX y otras librerías conservan
		 * su nombre original.
		 */
		if($type == 1 && $server == 1) {

			$sourceFile = 'musiclibrary_02.dat';

		} else {

			$sourceFile = $key.'.dat';
		}

		$sourcePath =
			__DIR__ .
			'/../../' .
			$types[$type] .
			'/' .
			$sourceFile;

		if(!file_exists($sourcePath)) {
			continue;
		}

		$res = null;
		$bits = null;

		$res = file_get_contents($sourcePath);

		$res = mb_convert_encoding(
			$res,
			'UTF-8',
			'UTF-8'
		);

		try {

			$res = ExploitPatch::url_base64_decode($res);
			$res = zlib_decode($res);

		} catch(Exception $e) {

			unlink($sourcePath);
			continue;
		}

		if($res === false || $res === null) {
			continue;
		}

		$res = explode('|', $res);

		/*
		 * ================================
		 * SFX
		 * ================================
		 */
		if(!$type) {

			for(
				$i = 0;
				$i < count($res);
				$i++
			) {

				$res[$i] = explode(
					';',
					$res[$i]
				);

				if($i === 0) {

					$library['version'] =
						$mainServerTime;

					$version =
						explode(
							',',
							$res[0][0]
						);

					$version[1] =
						$mainServerTime;

					$version =
						implode(
							',',
							$version
						);
				}

				for(
					$j = 1;
					$j <= count($res[$i]);
					$j++
				) {

					$bits =
						explode(
							',',
							$res[$i][$j]
						);

					switch($i) {

						case 0:

							if(
								empty(trim($bits[1])) ||
								empty($bits[0]) ||
								!is_numeric($bits[0])
							) {
								break;
							}

							if(
								empty(
									$idsConverter['originalIDs']
									[$server]
									[$bits[0]]
								)
							) {

								$idsConverter['count']++;

								while(
									in_array(
										$idsConverter['count'],
										$skipSFXIDs
									)
								) {
									$idsConverter['count']++;
								}

								$idsConverter['IDs']
								[$idsConverter['count']] = [
									'server' => $server,
									'ID' => $bits[0],
									'name' => $bits[1],
									'type' => $bits[2]
								];

								$idsConverter['originalIDs']
								[$server]
								[$bits[0]] =
									$idsConverter['count'];

								$bits[0] =
									$idsConverter['count'];

							} else {

								$bits[0] =
									$idsConverter['originalIDs']
									[$server]
									[$bits[0]];

								if(
									!isset(
										$idsConverter['IDs']
										[$bits[0]]['name']
									)
								) {

									$idsConverter['IDs']
									[$bits[0]] = [
										'server' => $server,
										'ID' => $bits[0],
										'name' => $bits[1],
										'type' => $bits[2]
									];
								}
							}

							if($bits[3] != 1) {

								if(
									empty(
										$idsConverter['originalIDs']
										[$server]
										[$bits[3]]
									)
								) {

									$idsConverter['count']++;

									while(
										in_array(
											$idsConverter['count'],
											$skipSFXIDs
										)
									) {
										$idsConverter['count']++;
									}

									$idsConverter['IDs']
									[$idsConverter['count']] = [
										'server' => $server,
										'ID' => $bits[3],
										'name' => $bits[1],
										'type' => 1
									];

									$idsConverter['originalIDs']
									[$server]
									[$bits[3]] =
										$idsConverter['count'];

									$bits[3] =
										$idsConverter['count'];

								} else {

									$bits[3] =
										$idsConverter['originalIDs']
										[$server]
										[$bits[3]];
								}

							} else {

								$bits[3] =
									$server + 1;
							}

							if($bits[2]) {

								$library['folders']
								[$bits[0]] = [
									'name' =>
										ExploitPatch::escapedat(
											$bits[1]
										),
									'type' => (int)$bits[2],
									'parent' => (int)$bits[3]
								];

							} else {

								$library['files']
								[$bits[0]] = [
									'name' =>
										ExploitPatch::escapedat(
											$bits[1]
										),
									'type' => (int)$bits[2],
									'parent' => (int)$bits[3],
									'bytes' => (int)$bits[4],
									'milliseconds' => (int)$bits[5]
								];
							}

							break;

						case 1:

							if(
								empty(trim($bits[0])) ||
								empty(trim($bits[1]))
							) {
								continue 2;
							}

							$library['credits']
							[
								ExploitPatch::escapedat(
									$bits[0]
								)
							] = [
								'name' =>
									ExploitPatch::escapedat(
										$bits[0]
									),
								'website' =>
									ExploitPatch::escapedat(
										$bits[1]
									)
							];

							break;
					}
				}
			}

		/*
		 * ================================
		 * MUSIC
		 * ================================
		 */
		} else {

			$version = $mainServerTime;

			array_shift($res);

			$x = 0;

			foreach($res AS &$data) {

				$data = rtrim(
					$data,
					';'
				);

				$music = explode(
					';',
					$data
				);

				foreach($music AS &$songString) {

					$song = explode(
						',',
						$songString
					);

					$originalID = $song[0];

					if(
						empty($song[0]) ||
						!is_numeric($song[0])
					) {
						continue;
					}

					/*
					 * =================================
					 * OFFICIAL GEOMETRY DASH MUSIC
					 * =================================
					 *
					 * Server 1
					 * Type 1 = songs
					 *
					 * El ID original NO se remapea.
					 *
					 * Ejemplo:
					 *
					 * 10013011
					 *      ↓
					 * 10013011
					 */
					if(
						$x == 1 &&
						$server == 1
					) {

						$song[0] =
							$originalID;

						$idsConverter['originalIDs']
						[$server]
						[$originalID] =
							$originalID;

					} else {

						/*
						 * =================================
						 * OTRAS LIBRERÍAS
						 * =================================
						 *
						 * Mantener sistema original
						 * de IDs internos.
						 */
						if(
							empty(
								$idsConverter['originalIDs']
								[$server]
								[$song[0]]
							)
						) {

							$idsConverter['count']++;

							$idsConverter['IDs']
							[$idsConverter['count']] = [
								'server' => $server,
								'ID' => $song[0],
								'type' => $x
							];

							$idsConverter['originalIDs']
							[$server]
							[$song[0]] =
								$idsConverter['count'];

							$song[0] =
								$idsConverter['count'];

						} else {

							$song[0] =
								$idsConverter['originalIDs']
								[$server]
								[$song[0]];
						}
					}

					switch($x) {

						/*
						 * ==========================
						 * AUTHORS
						 * ==========================
						 */
						case 0:

							$idsConverter['IDs']
							[$song[0]] =
							$library['authors']
							[$song[0]] = [
								'server' => $server,
								'type' => $x,
								'originalID' => $originalID,
								'authorID' => $song[0],
								'name' =>
									ExploitPatch::escapedat(
										$song[1]
									),
								'link' =>
									ExploitPatch::escapedat(
										$song[2]
									),
								'yt' =>
									ExploitPatch::escapedat(
										$song[3]
									)
							];

							break;

						/*
						 * ==========================
						 * SONGS
						 * ==========================
						 */
						case 1:

							/*
							 * Author ID.
							 */
							if(
								empty(
									$idsConverter['originalIDs']
									[$server]
									[$song[2]]
								)
							) {

								$idsConverter['count']++;

								$idsConverter['IDs']
								[$idsConverter['count']] = [
									'server' => $server,
									'ID' => $song[2],
									'type' => $x
								];

								$idsConverter['originalIDs']
								[$server]
								[$song[2]] =
									$idsConverter['count'];

								$song[2] =
									$idsConverter['count'];

							} else {

								$song[2] =
									$idsConverter['originalIDs']
									[$server]
									[$song[2]];
							}

							/*
							 * Tags.
							 */
							$tags = explode(
								'.',
								$song[5]
							);

							$newTags = [];

							foreach($tags AS &$tag) {

								if(empty($tag)) {
									continue;
								}

								if(
									empty(
										$idsConverter['originalIDs']
										[$server]
										[$tag]
									)
								) {

									$idsConverter['count']++;

									$idsConverter['IDs']
									[$idsConverter['count']] = [
										'server' => $server,
										'ID' => $tag,
										'type' => 2
									];

									$idsConverter['originalIDs']
									[$server]
									[$tag] =
										$idsConverter['count'];

									$tag =
										$idsConverter['count'];

								} else {

									$tag =
										$idsConverter['originalIDs']
										[$server]
										[$tag];
								}

								$newTags[] = $tag;
							}

							$newTags[] = $server;

							$tags =
								'.' .
								implode(
									'.',
									$newTags
								) .
								'.';

							/*
							 * Artists.
							 */
							$newArtists = [];

							$artists = explode(
								'.',
								$song[7]
							);

							foreach($artists AS &$artist) {

								if(empty($artist)) {
									continue;
								}

								if(
									empty(
										$idsConverter['originalIDs']
										[$server]
										[$artist]
									)
								) {

									$idsConverter['count']++;

									$idsConverter['IDs']
									[$idsConverter['count']] = [
										'server' => $server,
										'ID' => $artist,
										'type' => 0
									];

									$idsConverter['originalIDs']
									[$server]
									[$artist] =
										$idsConverter['count'];

									$artist =
										$idsConverter['count'];

								} else {

									$artist =
										$idsConverter['originalIDs']
										[$server]
										[$artist];
								}

								$newArtists[] = $artist;
							}

							$artists =
								implode(
									'.',
									$newArtists
								);

							/*
							 * Guardar canción.
							 */
							$idsConverter['IDs']
							[$song[0]] =
							$library['songs']
							[$song[0]] = [

								'server' => $server,
								'type' => $x,
								'originalID' => $originalID,
								'ID' => $song[0],

								'name' =>
									ExploitPatch::escapedat(
										$song[1]
									),

								'authorID' => $song[2],

								'size' => $song[3],

								'seconds' => $song[4],

								'tags' => $tags,

								'ncs' =>
									$song[6] ?: 0,

								'artists' => $artists,

								'externalLink' =>
									$song[8] ?: '',

								'new' =>
									$song[9] ?: 0,

								'priorityOrder' =>
									$song[10] ?: 0
							];

							break;

						/*
						 * ==========================
						 * TAGS
						 * ==========================
						 */
						case 2:

							$idsConverter['IDs']
							[$song[0]] =
							$library['tags']
							[$song[0]] = [

								'server' => $server,
								'type' => $x,
								'originalID' => $originalID,
								'ID' => $song[0],

								'name' =>
									ExploitPatch::escapedat(
										$song[1]
									)
							];

							break;
					}
				}

				$x++;
			}
		}
	}

	/*
	 * ==========================================================
	 * SFX LOCALES DEL GDPS
	 * ==========================================================
	 */
	if(!$type) {

		$sfxs = $db->prepare("
			SELECT sfxs.*, accounts.userName
			FROM sfxs
			JOIN accounts
				ON accounts.accountID = sfxs.reuploadID
		");

		$sfxs->execute();

		$sfxs = $sfxs->fetchAll();

		$folderID = $gdpsLibrary = [];

		$server = $serverIDs[null];

		foreach($sfxs AS &$customSFX) {

			if(
				!isset(
					$folderID[$customSFX['reuploadID']]
				)
			) {

				if(
					empty(
						$idsConverter['originalIDs']
						[$server]
						[$customSFX['reuploadID']]
					)
				) {

					$idsConverter['count']++;

					$idsConverter['IDs']
					[$idsConverter['count']] = [
						'server' => $server,
						'ID' => $customSFX['ID'],
						'name' =>
							$customSFX['userName'] .
							'\'s SFXs',
						'type' => 1
					];

					$idsConverter['originalIDs']
					[$server]
					[$customSFX['reuploadID']] =
						$idsConverter['count'];

					$newID =
						$idsConverter['count'];

				} else {

					$newID =
						$idsConverter['originalIDs']
						[$server]
						[$customSFX['reuploadID']];
				}

				$library['folders'][$newID] = [
					'name' =>
						ExploitPatch::escapedat(
							$customSFX['userName']
						) .
						'\'s SFXs',

					'type' => 1,

					'parent' =>
						(int)($server + 1)
				];

				$gdpsLibrary['folders'][$newID] = [
					'name' =>
						ExploitPatch::escapedat(
							$customSFX['userName']
						) .
						'\'s SFXs',

					'type' => 1,

					'parent' => 1
				];

				$folderID[
					$customSFX['reuploadID']
				] = true;
			}

			if(
				empty(
					$idsConverter['originalIDs']
					[$server]
					[$customSFX['ID'] + 8000000]
				)
			) {

				$idsConverter['count']++;

				$idsConverter['IDs']
				[$idsConverter['count']] = [
					'server' => $server,
					'ID' => $customSFX['ID'],
					'name' => $customSFX['name'],
					'type' => 0
				];

				$idsConverter['originalIDs']
				[$server]
				[$customSFX['ID'] + 8000000] =
					$idsConverter['count'];

				$customSFX['ID'] =
					$idsConverter['count'];

			} else {

				$customSFX['ID'] =
					$idsConverter['originalIDs']
					[$server]
					[$customSFX['ID'] + 8000000];
			}

			$library['files']
			[$customSFX['ID']] =
			$gdpsLibrary['files']
			[$customSFX['ID']] = [

				'name' =>
					ExploitPatch::escapedat(
						$customSFX['name']
					),

				'type' => 0,

				'parent' =>
					(int)$idsConverter['originalIDs']
					[$server]
					[$customSFX['reuploadID']],

				'bytes' =>
					(int)$customSFX['size'],

				'milliseconds' =>
					(int)(
						$customSFX['milliseconds'] / 10
					)
			];
		}

		$filesEncrypted =
		$creditsEncrypted = [];

		foreach(
			$library['folders']
			AS $id => &$folder
		) {

			$filesEncrypted[] =
				implode(
					',',
					[
						$id,
						$folder['name'],
						1,
						$folder['parent'],
						0,
						0
					]
				);
		}

		foreach(
			$library['files']
			AS $id => &$file
		) {

			$filesEncrypted[] =
				implode(
					',',
					[
						$id,
						$file['name'],
						0,
						$file['parent'],
						$file['bytes'],
						$file['milliseconds']
					]
				);
		}

		foreach(
			$library['credits']
			AS &$credit
		) {

			$creditsEncrypted[] =
				implode(
					',',
					[
						$credit['name'],
						$credit['website']
					]
				);
		}

		$encrypted =
			$version .
			";" .
			implode(';', $filesEncrypted) .
			"|" .
			implode(';', $creditsEncrypted) .
			';';

		$filesEncrypted =
		$creditsEncrypted = [];

		foreach(
			$gdpsLibrary['folders']
			AS $id => &$folder
		) {

			$filesEncrypted[] =
				implode(
					',',
					[
						$id,
						$folder['name'],
						1,
						$folder['parent'],
						0,
						0
					]
				);
		}

		foreach(
			$gdpsLibrary['files']
			AS $id => &$file
		) {

			$filesEncrypted[] =
				implode(
					',',
					[
						$id,
						$file['name'],
						0,
						$file['parent'],
						$file['bytes'],
						$file['milliseconds']
					]
				);
		}

		$creditsEncrypted[] =
			implode(
				',',
				[
					$gdps,
					$_SERVER['SERVER_NAME']
				]
			);

		$gdpsEncrypted =
			$version .
			";" .
			implode(';', $filesEncrypted) .
			"|" .
			implode(';', $creditsEncrypted) .
			';';

	/*
	 * ==========================================================
	 * MUSIC LOCAL DEL GDPS
	 * ==========================================================
	 */
	} else {

		$songs = $db->prepare("
			SELECT songs.*, accounts.userName
			FROM songs
			JOIN accounts
				ON accounts.accountID = songs.reuploadID
			WHERE isDisabled = 0
		");

		$songs->execute();

		$songs = $songs->fetchAll();

		$folderID =
		$accIDs =
		$gdpsLibrary = [];

		$c = 100;

		foreach($songs AS &$customSongs) {

			$c++;

			/*
			 * Autor de la canción.
			 */
			$authorName =
				trim(
					ExploitPatch::rucharclean(
						ExploitPatch::escapedat(
							ExploitPatch::translit(
								$customSongs['authorName']
							)
						),
						40
					)
				);

			if(empty($authorName)) {
				$authorName = 'Reupload';
			}

			/*
			 * Crear autor si no existe.
			 */
			if(empty($folderID[$authorName])) {

				$folderID[$authorName] = $c;

				$library['authors']
				[
					$serverIDs[null] .
					0 .
					$folderID[$authorName]
				]
				=
				$gdpsLibrary['authors']
				[
					$serverIDs[null] .
					0 .
					$folderID[$authorName]
				]
				= [

					'authorID' =>
						(int)(
							$serverIDs[null] .
							0 .
							$folderID[$authorName]
						),

					'name' =>
						$authorName,

					'link' => ' ',

					'yt' => ' '
				];
			}

			/*
			 * Crear tag del usuario.
			 */
			if(
				empty(
					$accIDs[
						$customSongs['reuploadID']
					]
				)
			) {

				$c++;

				$accIDs[
					$customSongs['reuploadID']
				] = $c;

				$library['tags']
				[
					$serverIDs[null] .
					0 .
					$accIDs[
						$customSongs['reuploadID']
					]
				]
				=
				$gdpsLibrary['tags']
				[
					$serverIDs[null] .
					0 .
					$accIDs[
						$customSongs['reuploadID']
					]
				]
				= [

					'ID' =>
						(int)(
							$serverIDs[null] .
							0 .
							$accIDs[
								$customSongs['reuploadID']
							]
						),

					'name' =>
						ExploitPatch::rucharclean(
							ExploitPatch::escapedat(
								$customSongs['userName']
							),
							30
						)
				];
			}

			/*
			 * Limpiar nombre.
			 */
			$customSongs['name'] =
				trim(
					ExploitPatch::rucharclean(
						ExploitPatch::escapedat(
							ExploitPatch::translit(
								$customSongs['name']
							)
						),
						40
					)
				);

			/*
			 * Añadir música local del GDPS.
			 */
			$library['songs']
			[$customSongs['ID']]
			=
			$gdpsLibrary['songs']
			[$customSongs['ID']]
			= [

				'ID' =>
					$customSongs['ID'],

				'name' =>
					!empty($customSongs['name'])
					? $customSongs['name']
					: 'Unnamed',

				'authorID' =>
					(int)(
						$serverIDs[null] .
						0 .
						$folderID[$authorName]
					),

				'size' =>
					$customSongs['size'] *
					1024 *
					1024,

				'seconds' =>
					$customSongs['duration'],

				'tags' =>
					'.' .
					$serverIDs[null] .
					'.' .
					$serverIDs[null] .
					0 .
					$accIDs[
						$customSongs['reuploadID']
					] .
					'.',

				'ncs' => 0,

				'artists' => '',

				'externalLink' =>
					urlencode(
						$customSongs['download']
					),

				'new' =>
					(
						$customSongs['reuploadTime'] >
						time() - 604800
						? 1
						: 0
					),

				'priorityOrder' => 0
			];
		}

		/*
		 * ==========================================
		 * LIBRARY COMPLETA
		 * ==========================================
		 */

		$authorsEncrypted =
		$songsEncrypted =
		$tagsEncrypted = [];

		foreach(
			$library['authors']
			AS &$authorList
		) {

			unset($authorList['server']);
			unset($authorList['type']);
			unset($authorList['originalID']);

			$authorsEncrypted[] =
				implode(
					',',
					$authorList
				);
		}

		foreach(
			$library['songs']
			AS &$songsList
		) {

			unset($songsList['server']);
			unset($songsList['type']);
			unset($songsList['originalID']);

			$songsEncrypted[] =
				implode(
					',',
					$songsList
				);
		}

		foreach(
			$library['tags']
			AS &$tagsList
		) {

			unset($tagsList['server']);
			unset($tagsList['type']);
			unset($tagsList['originalID']);

			$tagsEncrypted[] =
				implode(
					',',
					$tagsList
				);
		}

		/*
		 * gdps.dat
		 */
		$encrypted =
			$version .
			"|" .
			implode(';', $authorsEncrypted) .
			";|" .
			implode(';', $songsEncrypted) .
			";|" .
			implode(';', $tagsEncrypted) .
			';';

		/*
		 * standalone.dat
		 */
		$authorsEncrypted =
		$songsEncrypted =
		$tagsEncrypted = [];

		foreach(
			$gdpsLibrary['authors']
			AS &$authorList
		) {

			unset($authorList['server']);
			unset($authorList['type']);
			unset($authorList['originalID']);

			$authorsEncrypted[] =
				implode(
					',',
					$authorList
				);
		}

		foreach(
			$gdpsLibrary['songs']
			AS &$songsList
		) {

			unset($songsList['server']);
			unset($songsList['type']);
			unset($songsList['originalID']);

			$songsEncrypted[] =
				implode(
					',',
					$songsList
				);
		}

		foreach(
			$gdpsLibrary['tags']
			AS &$tagsList
		) {

			unset($tagsList['server']);
			unset($tagsList['type']);
			unset($tagsList['originalID']);

			$tagsEncrypted[] =
				implode(
					',',
					$tagsList
				);
		}

		$gdpsEncrypted =
			$version .
			"|" .
			implode(';', $authorsEncrypted) .
			";|" .
			implode(';', $songsEncrypted) .
			";|" .
			implode(';', $tagsEncrypted) .
			';';
	}

	/*
	 * ==========================================================
	 * GUARDAR IDS
	 * ==========================================================
	 */
	file_put_contents(
		__DIR__ .
		'/../../' .
		$types[$type] .
		'/ids.json',
		json_encode(
			$idsConverter,
			JSON_PRETTY_PRINT |
			JSON_INVALID_UTF8_IGNORE
		)
	);

	/*
	 * ==========================================================
	 * GENERAR gdps.dat
	 * ==========================================================
	 */
	$encrypted =
		zlib_encode(
			$encrypted,
			ZLIB_ENCODING_DEFLATE
		);

	$encrypted =
		ExploitPatch::url_base64_encode(
			$encrypted
		);

	file_put_contents(
		__DIR__ .
		'/../../' .
		$types[$type] .
		'/gdps.dat',
		$encrypted
	);

	/*
	 * ==========================================================
	 * GENERAR standalone.dat
	 * ==========================================================
	 */
	$gdpsEncrypted =
		zlib_encode(
			$gdpsEncrypted,
			ZLIB_ENCODING_DEFLATE
		);

	$gdpsEncrypted =
		ExploitPatch::url_base64_encode(
			$gdpsEncrypted
		);

	file_put_contents(
		__DIR__ .
		'/../../' .
		$types[$type] .
		'/standalone.dat',
		$gdpsEncrypted
	);
}

	public function getAudioDuration($file) {
		require_once(__DIR__.'/../../config/getid3/getid3.php');
		$getID3 = new getID3;
		$info = $getID3->analyze($file);
		$result = (isset($info['playtime_seconds']) ? (int)($info['playtime_seconds']) : false);
		return $result;
	}
	public function convertSFX($file, $server, $name, $token) {
		require __DIR__."/../../config/dashboard.php";
		if(!$convertEnabled) return false;
		$link = $convertSFXAPI[rand(0, count($convertSFXAPI) - 1)];
		$filePath = $file['tmp_name'];
		$type = $file['type'];
		$post = [
			'name' => $name,
			'token' => $token,
			'server' => $server,
			'file' => new CURLFile(realpath($filePath), $type, $filePath)
		];
		$curl = curl_init($link.'/convert');
		curl_setopt_array($curl, [
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_RETURNTRANSFER => 1,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $post
		]);
			$curl = curl_init($link.'/res');
		curl_setopt_array($curl, [
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_RETURNTRANSFER => 1,
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $post
		]);
		$response = json_decode(curl_exec($curl), true);
		$result = isset($response['success']) ? $response['success'] : false;
		return $result;
	}

public function getLibrarySongInfo($id, $type = 'music', $extraLibrary = false) {

	require __DIR__ . "/../../config/dashboard.php";

	/*
	 * ==========================================================
	 * IDS.JSON
	 * ==========================================================
	 */

	$idsPath =
		__DIR__ .
		'/../../' .
		$type .
		'/ids.json';

	if(!file_exists($idsPath)) {
		return false;
	}


	/*
	 * ==========================================================
	 * CUSTOM LIBRARIES
	 * ==========================================================
	 */

	$servers = [];
	$serverNames = [];
	$serverTypes = [];

	foreach($customLibrary AS $customLib) {

		$libraryID =
			(int)$customLib[0];

		$servers[$libraryID] =
			$customLib[2];

		$serverNames[$libraryID] =
			$customLib[1];

		$serverTypes[$libraryID] =
			isset($customLib[3])
			? (int)$customLib[3]
			: 2;
			
		$serverModes[$libraryID] =
         $customLib[4] ?? 'standard';	
	}


	/*
	 * ==========================================================
	 * IDS
	 * ==========================================================
	 */

	$library =
		$extraLibrary
		? $extraLibrary
		: json_decode(
			file_get_contents($idsPath),
			true
		);


	if(
		!is_array($library) ||
		!isset($library['IDs']) ||
		!is_array($library['IDs'])
	) {
		return false;
	}


	/*
	 * El ID público puede llegar como string.
	 */

	$id = (string)$id;


	/*
	 * ==========================================================
	 * BUSCAR ID TRANSFORMADO
	 * ==========================================================
	 *
	 * Ejemplo:
	 *
	 * Cliente:
	 *     8003283
	 *
	 * ids.json:
	 *
	 * "8003283": {
	 *     "server": 3,
	 *     "originalID": 12345,
	 *     "ID": 8003283
	 * }
	 *
	 * Por lo tanto:
	 *
	 * ID público      = 8003283
	 * ID original     = 12345
	 *
	 * NUNCA debemos usar 8003283 como ID de la canción
	 * de Neo PS.
	 *
	 */

	if(!isset($library['IDs'][$id])) {
		return false;
	}


	/*
	 * ==========================================================
	 * MUSIC
	 * ==========================================================
	 */

	if($type === 'music') {

		$song =
			$library['IDs'][$id];


		/*
		 * Solamente canciones.
		 */

		if(
			!isset($song['type']) ||
			(int)$song['type'] !== 1
		) {
			return false;
		}


		/*
		 * ------------------------------------------------------
		 * SERVER
		 * ------------------------------------------------------
		 */

		$server =
			isset($song['server'])
			? (int)$song['server']
			: 0;


		/*
		 * IMPORTANTE:
		 *
		 * originalID es el ID real dentro del servidor.
		 *
		 * Si no existe, usamos el ID público solamente como
		 * fallback para compatibilidad con entradas antiguas.
		 */

		$originalID =
			isset($song['originalID']) &&
			(string)$song['originalID'] !== ''
			? (string)$song['originalID']
			: $id;


		/*
		 * ------------------------------------------------------
		 * AUTHOR
		 * ------------------------------------------------------
		 */

		$author = [];

		if(
			isset($song['authorID']) &&
			isset(
				$library['IDs'][
					(string)$song['authorID']
				]
			)
		) {

			$author =
				$library['IDs'][
					(string)$song['authorID']
				];
		}


		/*
		 * ======================================================
		 * DETECTAR SERVIDOR LOCAL
		 * ======================================================
		 *
		 * No usamos server = 3 directamente.
		 *
		 * El servidor local es el que tenga URL NULL.
		 */

		$localServerID = null;

		foreach($customLibrary AS $customLib) {

			if(
				array_key_exists(2, $customLib) &&
				$customLib[2] === null
			) {

				$localServerID =
					(int)$customLib[0];

				break;
			}
		}


		$isLocalServer =
			(
				$localServerID !== null &&
				$server === $localServerID
			);


		$localDownload = '';


		/*
		 * ======================================================
		 * NEO PS / CANCIÓN LOCAL
		 * ======================================================
		 *
		 * Se busca usando ORIGINAL ID.
		 *
		 * Ejemplo:
		 *
		 * ID público:
		 *     8003283
		 *
		 * originalID:
		 *     12345
		 *
		 * Archivo:
		 *     dashboard/songs/12345.ogg
		 *
		 * NO:
		 *     dashboard/songs/8003283.ogg
		 */

		if($isLocalServer) {

			$songsPath =
				__DIR__ .
				'/../../dashboard/songs/';


			/*
			 * Extensiones conocidas.
			 */

			$extensions = [
				'ogg',
				'mp3',
				'wav',
				'm4a'
			];


			foreach($extensions AS $extension) {

				$localFile =
					$songsPath .
					$originalID .
					'.' .
					$extension;


				if(
					is_file($localFile) &&
					is_readable($localFile)
				) {

					$localDownload =
						'/dashboard/songs/' .
						rawurlencode(
							basename($localFile)
						);

					break;
				}
			}

			/*
			 * Si no encontramos una extensión conocida,
			 * buscamos ID.*
			 */

			if($localDownload === '') {

				$matches =
					glob(
						$songsPath .
						$originalID .
						'.*'
					);

				if(is_array($matches)) {

					foreach($matches AS $match) {

						if(
							!is_file($match) ||
							!is_readable($match)
						) {
							continue;
						}

					$extension =
							strtolower(
							pathinfo(
								$match,
									PATHINFO_EXTENSION
							)
					);

						if(
							!in_array(
								$extension,
								$extensions,
								true
							)
						) {
							continue;
						}
						$localDownload =
							'/dashboard/songs/' .
							rawurlencode(
								basename($match)
							);

						break;
					}
				}
			}
		}


		/*
		 * ======================================================
		 * DOWNLOAD
		 * ======================================================
		 */
		$link = '';
		/*
		 * ------------------------------------------------------
		 * 1. NEO PS / LOCAL
		 * ------------------------------------------------------
		 */

		if($localDownload !== '') {

			$link =
				$localDownload;
		}


		/*
		 * ------------------------------------------------------
		 * 2. SERVIDOR EXTERNO
		 * ------------------------------------------------------
		 *
		 * Si la biblioteca proporciona un externalLink válido,
		 * lo usamos primero.
		 *
		 * Esto es importante para servidores como Song File Hub,
		 * donde el formato de descarga puede ser diferente.
		 */

		elseif(
			!$isLocalServer &&
			isset($servers[$server]) &&
			$servers[$server] !== null
		) {

			/*
			 * externalLink de ids.json
			 */

			$externalLink =
				isset($song['externalLink'])
				? trim(
					(string)$song['externalLink']
				)
				: '';


			/*
			 * Si viene URL absoluta, utilizarla.
			 */

			if(
				$externalLink !== '' &&
				preg_match(
					'#^https?://#i',
					$externalLink
				)
			) {
				$link =
					$externalLink;
			} else {

				/*
				 * Fallback para servidores compatibles con
				 * el sistema estándar de GDPS.
				 */

			$serverURL = rtrim(
    $servers[$server],
    '/'
);

$token = $this->randomString(11);
$expires = time() + 3600;

if(
    ($serverModes[$server] ?? 'standard') === 'handler'
) {

    $link = $serverURL .
        '/music/handler.php?' .
        http_build_query([
            'request' => $originalID . '.ogg',
            'token' => $token,
            'expires' => $expires
        ]);

} else {

    $link = $serverURL .
        '/music/' .
        rawurlencode($originalID) .
        '.ogg?token=' .
        rawurlencode($token) .
        '&expires=' .
        rawurlencode($expires);
}
			}
		}


		/*
		 * ------------------------------------------------------
		 * 3. SERVIDOR CONOCIDO PERO SIN ARCHIVO
		 * ------------------------------------------------------
		 *
		 * IMPORTANTE:
		 *
		 * NO hacemos fallback a Newgrounds.
		 *
		 * La existencia de la entrada en ids.json significa
		 * que esta canción ya pertenece a una biblioteca.
		 */

		else {

			$link = '';
		}

		/*
		 * ======================================================
		 * RESULTADO
		 * ======================================================
		 */

		return [
			'server' =>
				$server,
			'serverName' =>
				$serverNames[$server] ?? '',
			'serverURL' =>
				$servers[$server] ?? null,
			'serverType' =>
				$serverTypes[$server] ?? 0,
			/*
			 * ID público que conoce el cliente.
			 */
			'ID' =>
				$id,
			/*
			 * ID real dentro de la biblioteca.
			 */
			'originalID' =>
				$originalID,
			'name' =>
				$song['name'] ?? '',
			'authorID' =>
				$song['authorID'] ?? 0,
			'authorName' =>
				$author['name'] ?? '',
			'size' =>
				isset($song['size'])
				? round(
					$song['size'] /
					1024 /
					1024,
					2
				)
				: 0,
			'download' =>
				$link,
			'seconds' =>
				$song['seconds'] ?? 0,
			'tags' =>
				$song['tags'] ?? '',
			'ncs' =>
				$song['ncs'] ?? 0,
			'artists' =>
				$song['artists'] ?? '',
			'externalLink' =>
				$song['externalLink'] ?? '',
			'new' =>
				$song['new'] ?? 0,
			'priorityOrder' =>
				$song['priorityOrder'] ?? 0,
			'isLocalSong' =>
				($localDownload !== ''),

			/*
			 * Indica que ids.json reconoce esta canción.
			 *
			 * El handler puede usar esto para evitar cualquier
			 * fallback accidental a Newgrounds.
			 */
			'isMappedSong' =>
				true,
			'isLocalServer' =>
				$isLocalServer
		];
	}

	/*
	 * ==========================================================
	 * SFX
	 * ==========================================================
	 *
	 * Esta parte conserva el funcionamiento anterior.
	 */

	$SFX =
		$library['IDs'][$id];

	$server =
		isset($SFX['server'])
		? (int)$SFX['server']
		: 0;

	$token =
		$this->randomString(11);

	$expires =
		time() + 3600;
	$link = '';

	if(
		isset($servers[$server]) &&
		$servers[$server] !== null
	) {
		$link =
			rtrim(
				$servers[$server],
				'/'
			) .
			'/sfx/s' .
			rawurlencode(
				$SFX['ID']
			) .
			'.ogg?token=' .
			rawurlencode($token) .
			'&expires=' .
			rawurlencode($expires);

		$isLocalSFX = false;
	} else {

		$link =
			$this->getSFXInfo(
				$SFX['ID'],
				'download'
			);
		$isLocalSFX = true;
	}
	return [

		'isLocalSFX' =>
			$isLocalSFX,
		'server' =>
			$server,
		'ID' =>
			$id,
		'name' =>
			$SFX['name'] ?? '',
		'download' =>
			$link,
		'originalID' =>
			$SFX['ID']
	];
  $this->generateDATFile(
			$id
		);
}

	public function getLibrarySongAuthorInfo($id) {
		require __DIR__."/../../config/dashboard.php";
		if(!file_exists(__DIR__.'/../../music/ids.json')) return false;
		$library = json_decode(file_get_contents(__DIR__.'/../../music/ids.json'), true);
		if(!isset($library['IDs'][$id])) return false;
		return $library['IDs'][$id];
	}
