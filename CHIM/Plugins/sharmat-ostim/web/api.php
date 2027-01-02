<?php

/**
 * JSON endpoint for the CHIM 4 "OStim Scenes" management page.
 * Served at /ui/plugin/sharmat-ostim/web/api.php by CHIM's PluginWebFolder.
 */
declare(strict_types=1);

use SharmatOStim\Actions\ActionCatalog;
use SharmatOStim\Actions\SharmatAction;
use SharmatOStim\ArousalTracker;
use SharmatOStim\ContactTracker;
use SharmatOStim\DefeatTracker;
use SharmatOStim\DeviceTracker;
use SharmatOStim\FertilityLineageReader;
use SharmatOStim\FertilityPromptStore;
use SharmatOStim\FertilityTracker;
use SharmatOStim\HistoryLog;
use SharmatOStim\IntimacyMemory;
use SharmatOStim\IntimacyProfileGenerator;
use SharmatOStim\IntimacyProfileStore;
use SharmatOStim\PromptRegistry;
use SharmatOStim\RequestCache;
use SharmatOStim\SceneCatalog;
use SharmatOStim\SceneDescriptionGenerator;
use SharmatOStim\SceneImportParser;
use SharmatOStim\SentimentGate;
use SharmatOStim\SkoomaPromptStore;
use SharmatOStim\SkoomaTracker;
use SharmatOStim\SpeakStyleStore;
use SharmatOStim\TuningStore;
use SharmatOStim\WorkerLedger;
use SharmatOStim\Workers\ProfileBackfillWorker;
use SharmatOStim\Workers\SceneDescriptionWorker;
use Chim\Workers\WorkerLimits;

$requestCache = new RequestCache();
$catalog = new SceneCatalog($requestCache);
$fertilityTracker = new FertilityTracker($requestCache);
$fertilityPrompts = new FertilityPromptStore($requestCache);
$lineageReader = new FertilityLineageReader($requestCache);
$profileStore = new IntimacyProfileStore($requestCache);
$intimacyMemory = new IntimacyMemory($requestCache);
$styleStore = new SpeakStyleStore($requestCache);
$promptRegistry = new PromptRegistry($requestCache);
$tuningStore = new TuningStore($requestCache);
$profileGenerator = new IntimacyProfileGenerator($profileStore, null, $styleStore, $promptRegistry);
$skoomaTracker = new SkoomaTracker($requestCache);
$skoomaPrompts = new SkoomaPromptStore($requestCache);
$arousalTracker = new ArousalTracker($requestCache);
$workerLedger = new WorkerLedger($requestCache);
$historyLog = new HistoryLog($requestCache);
$contactTracker = new ContactTracker($requestCache);
$deviceTracker = new DeviceTracker($requestCache);
$defeatTracker = new DefeatTracker($requestCache);
$sceneDescGenerator = new SceneDescriptionGenerator($catalog, $promptRegistry);
$profileWorker = new ProfileBackfillWorker($context, $profileStore, $profileGenerator, $requestCache);
$sceneDescWorker = new SceneDescriptionWorker($context, $catalog, $sceneDescGenerator);
$action = strtolower(trim((string) ($_GET['action'] ?? 'list')));
$method = strtoupper($web->method());

$sendJson = static function (int $status, array $payload): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
};

try {
    if ($action === 'stats' && $method === 'GET') {
        $sendJson(200, ['ok' => true, 'stats' => $catalog->stats($context)]);
        return;
    }

    if ($action === 'fertility_state' && $method === 'GET') {
        $sendJson(200, [
            'ok' => true,
            'actors' => $fertilityTracker->allActors($context),
            'lineage' => $lineageReader->status($context),
        ]);
        return;
    }

    if ($action === 'fertility_prompts' && $method === 'GET') {
        $sendJson(200, [
            'ok' => true,
            'prompts' => $fertilityPrompts->getAll($context),
            'defaults' => FertilityPromptStore::defaults(),
        ]);
        return;
    }

    if ($action === 'npc_list' && $method === 'GET') {
        $q = trim((string) ($_GET['q'] ?? ''));
        $filter = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
        $limit = max(1, min(300, (int) ($_GET['limit'] ?? 200)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $npcs = $context->core()->npcs()->list($q, $limit, $offset);
        $items = [];
        $configured = 0;
        $aiCount = 0;
        $userCount = 0;
        foreach ($npcs as $npc) {
            $cid = (int) ($npc['characterId'] ?? 0);
            $prof = $cid > 0 ? $profileStore->get($context, $cid) : null;
            $src = $prof !== null ? (string) ($prof['source'] ?? 'user') : null;
            if ($prof !== null) {
                $configured++;
                if ($src === 'ai') {
                    $aiCount++;
                } else {
                    $userCount++;
                }
            }
            if ($filter === 'configured' && $prof === null) {
                continue;
            }
            if ($filter === 'ai' && $src !== 'ai') {
                continue;
            }
            if ($filter === 'user' && $src !== 'user') {
                continue;
            }
            if ($filter === 'missing' && $prof !== null) {
                continue;
            }
            $items[] = [
                'character_id' => $cid,
                'name' => (string) ($npc['name'] ?? ''),
                'has_profile' => $prof !== null,
                'source' => $src,
                'speak_style' => $prof !== null ? (string) ($prof['speak_style'] ?? '') : '',
                'orientation' => $prof !== null ? (string) ($prof['orientation'] ?? '') : '',
                'is_worker' => $prof !== null ? (bool) ($prof['is_worker'] ?? false) : false,
                'is_bound' => $prof !== null ? (bool) ($prof['is_bound'] ?? false) : false,
                'is_bold' => $prof !== null ? (bool) ($prof['is_bold'] ?? false) : false,
                'normal_kink_count' => $prof !== null ? count($prof['normal_kinks'] ?? []) : 0,
                'secret_kink_count' => $prof !== null ? count($prof['secret_kinks'] ?? []) : 0,
            ];
        }
        $sendJson(200, [
            'ok' => true,
            'items' => $items,
            'stats' => [
                'listed' => count($npcs),
                'configured' => $configured,
                'ai' => $aiCount,
                'user' => $userCount,
                'missing' => max(0, count($npcs) - $configured),
            ],
        ]);
        return;
    }

    if ($action === 'npc_get' && $method === 'GET') {
        $cid = (int) ($_GET['character_id'] ?? 0);
        if ($cid <= 0) {
            $sendJson(400, ['ok' => false, 'error' => 'Invalid character_id.']);
            return;
        }
        $npc = $context->core()->npcs()->get($cid);
        $name = is_array($npc) ? (string) ($npc['name'] ?? '') : '';
        $profile = $profileStore->get($context, $cid);
        $decay = (float) max(0, min(60, (int) $context->setting('arousal_decay_per_hour')));
        $window = max(120, min(3600, (int) $context->setting('worker_paid_window_seconds')));
        $sendJson(200, [
            'ok' => true,
            'character_id' => $cid,
            'npc' => $npc,
            'profile' => $profile,
            'defaults' => IntimacyProfileStore::defaults(),
            'memory' => $intimacyMemory->findForActor($context, $cid, $name),
            'skooma' => $skoomaTracker->getActorState($context, $cid, $name),
            'arousal' => $arousalTracker->getState($context, $cid, $name, 0, $decay),
            'worker_ledger' => $workerLedger->getState($context, $cid, $name, $profile ?? [], null, false, $window, 0, $tuningStore->getAll($context)),
            'tag_banks' => $profileStore->getTagBanks($context),
            'speak_styles' => array_values($styleStore->all($context)),
            'generator_intensity' => IntimacyProfileGenerator::resolveIntensity($context),
            'intensity_levels' => array_values(IntimacyProfileGenerator::INTENSITY_META),
            'enums' => [
                'speak_styles' => $styleStore->ids($context),
                'profanity_levels' => IntimacyProfileStore::PROFANITY_LEVELS,
                'orientations' => IntimacyProfileStore::ORIENTATIONS,
                'relationship_prefs' => IntimacyProfileStore::RELATIONSHIP_PREFS,
                'spousal_statuses' => IntimacyProfileStore::SPOUSAL_STATUSES,
                'privacy_prefs' => IntimacyProfileStore::PRIVACY_PREFS,
                'worker_types' => IntimacyProfileStore::WORKER_TYPES,
                'hard_limits' => IntimacyProfileStore::DEFAULT_HARD_LIMITS,
            ],
        ]);
        return;
    }

    if ($action === 'kink_tags_get' && $method === 'GET') {
        $sendJson(200, ['ok' => true, 'tag_banks' => $profileStore->getTagBanks($context)]);
        return;
    }

    if ($action === 'speak_styles_list' && $method === 'GET') {
        $sendJson(200, ['ok' => true, 'styles' => array_values($styleStore->all($context))]);
        return;
    }

    if ($action === 'prompts_catalog' && $method === 'GET') {
        $buildCatalog = static function () use ($context, $promptRegistry, $fertilityPrompts, $skoomaPrompts): array {
            $categories = PromptRegistry::categories();
            $categories[] = ['id' => 'fertility', 'label' => 'Fertility & Pregnancy', 'description' => 'Pregnancy trimesters, postpartum recovery, cycle phases, events, and family lineage prompts.'];
            $categories[] = ['id' => 'skooma', 'label' => 'Skooma & Substances', 'description' => 'Stage 1/2/3 highs, Sleeping Tree Sap haze, addiction bargains, and player-high awareness.'];

            $items = $promptRegistry->listForUi($context);

            $fertAll = $fertilityPrompts->getAll($context);
            $fertDef = FertilityPromptStore::defaults();
            foreach ($fertDef as $k => $def) {
                $val = (string) ($fertAll[$k] ?? $def);
                $items[] = [
                    'key' => $k,
                    'store' => 'fertility',
                    'category' => 'fertility',
                    'label' => ucwords(str_replace('_', ' ', $k)),
                    'description' => 'Fertility Mode template (saved in FertilityPromptStore).',
                    'placeholders' => ['npc', 'player', 'father', 'mother', 'progress', 'recovery_day', 'cause', 'health'],
                    'value' => $val,
                    'default' => $def,
                    'customized' => trim($val) !== trim($def),
                ];
            }

            $skAll = $skoomaPrompts->getAll($context);
            $skDef = SkoomaPromptStore::defaults();
            foreach ($skDef as $k => $def) {
                $val = (string) ($skAll[$k] ?? $def);
                $items[] = [
                    'key' => $k,
                    'store' => 'skooma',
                    'category' => 'skooma',
                    'label' => ucwords(str_replace('_', ' ', $k)),
                    'description' => 'Skooma & substances template (saved in SkoomaPromptStore).',
                    'placeholders' => ['substance', 'hours_left', 'item'],
                    'value' => $val,
                    'default' => $def,
                    'customized' => trim($val) !== trim($def),
                ];
            }

            return ['categories' => $categories, 'items' => $items];
        };
        $sendJson(200, ['ok' => true] + $buildCatalog());
        return;
    }

    if ($action === 'tuning_catalog' && $method === 'GET') {
        $sendJson(200, [
            'ok' => true,
            'categories' => TuningStore::categories(),
            'items' => $tuningStore->listForUi($context),
            'overrides' => $tuningStore->getOverrides($context),
        ]);
        return;
    }

    if ($action === 'export_customizations' && $method === 'GET') {
        $bundle = [
            'format' => 'sharmat-ostim-customizations',
            'version' => '1.1.0',
            'exported_at' => gmdate('c'),
            'prompt_overrides' => $promptRegistry->getOverrides($context),
            'tuning_overrides' => $tuningStore->getOverrides($context),
            'fertility_prompts' => $fertilityPrompts->getAll($context),
            'skooma_prompts' => $skoomaPrompts->getAll($context),
            'skooma_match_terms' => $skoomaPrompts->getMatchTerms($context),
            'speak_styles' => array_values($styleStore->all($context)),
            'tag_banks' => $profileStore->getTagBanks($context),
        ];
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="sharmat-ostim-customizations.json"');
        header('Cache-Control: no-store');
        echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($action === 'history_list' && $method === 'GET') {
        $q = (string) ($_GET['q'] ?? '');
        $kind = (string) ($_GET['kind'] ?? '');
        $actor = (string) ($_GET['actor'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 40)));
        $sendJson(200, ['ok' => true] + $historyLog->search($context, $q, $kind, $actor, $page, $perPage) + ['stats' => $historyLog->stats($context)]);
        return;
    }

    if ($action === 'history_export' && $method === 'GET') {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="sharmat-ostim-history.json"');
        header('Cache-Control: no-store');
        echo json_encode(['format' => 'sharmat-ostim-history', 'version' => '1.1.0', 'entries' => $historyLog->exportAll($context)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($action === 'skooma_state' && $method === 'GET') {
        $sendJson(200, [
            'ok' => true,
            'actors' => $skoomaTracker->allActors($context),
            'tts_fx_enabled' => (bool) $context->setting('skooma_tts_fx_enabled'),
            'tempo' => [
                1 => (float) $context->setting('skooma_tts_tempo_1'),
                2 => (float) $context->setting('skooma_tts_tempo_2'),
                3 => (float) $context->setting('skooma_tts_tempo_3'),
            ],
        ]);
        return;
    }

    if ($action === 'skooma_prompts' && $method === 'GET') {
        $sendJson(200, [
            'ok' => true,
            'prompts' => $skoomaPrompts->getAll($context),
            'defaults' => SkoomaPromptStore::defaults(),
            'match_terms' => $skoomaPrompts->getMatchTerms($context),
            'default_match_terms' => SkoomaPromptStore::defaultMatchTerms(),
        ]);
        return;
    }

    if ($action === 'list' && $method === 'GET') {
        $q = (string) ($_GET['q'] ?? '');
        $modpack = (string) ($_GET['modpack'] ?? '');
        $source = (string) ($_GET['source'] ?? '');
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($_GET['per_page'] ?? 40)));
        $data = $catalog->search($context, $q, $modpack, $source, $page, $perPage);
        $stats = $catalog->stats($context);
        $sendJson(200, ['ok' => true] + $data + ['stats' => $stats]);
        return;
    }

    if ($action === 'physical_state' && $method === 'GET') {
        $tuning = $tuningStore->getAll($context);
        $sendJson(200, [
            'ok' => true,
            'contacts' => $contactTracker->allActive($context, (int) ($tuning['cbpc_ttl_seconds'] ?? ContactTracker::DEFAULT_TTL_SECONDS)),
            'devices' => $deviceTracker->allActors($context),
            'defeats' => $defeatTracker->allActive($context, (int) ($tuning['acheron_defeat_ttl_sec'] ?? DefeatTracker::DEFAULT_TTL_SECONDS)),
            'toggles' => [
                'cbpc_enabled' => (bool) $context->setting('cbpc_enabled'),
                'cbpc_flatscreen_allow' => (bool) $context->setting('cbpc_flatscreen_allow'),
                'ddi_enabled' => (bool) $context->setting('ddi_enabled'),
                'acheron_enabled' => (bool) $context->setting('acheron_enabled'),
            ],
        ]);
        return;
    }

    if ($action === 'workers_status' && $method === 'GET') {
        $sendJson(200, [
            'ok' => true,
            'workers' => [
                [
                    'name' => $profileWorker->name(),
                    'description' => $profileWorker->description(),
                    'enabled' => (bool) $context->setting('background_auto_profiling'),
                    'pending_units' => $profileWorker->pendingUnits(),
                ],
                [
                    'name' => $sceneDescWorker->name(),
                    'description' => $sceneDescWorker->description(),
                    'enabled' => (bool) $context->setting('background_scene_descriptions'),
                    'pending_units' => $sceneDescWorker->pendingUnits(),
                ],
            ],
            'scene_stats' => $catalog->stats($context),
            'pending_descriptions' => $catalog->pendingDescriptionCount($context),
        ]);
        return;
    }

    if ($action === 'export' && $method === 'GET') {
        $bundle = $catalog->exportAll($context);
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="sharmat-ostim-scenes-export.json"');
        header('Cache-Control: no-store');
        echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return;
    }

    if ($method !== 'POST') {
        $sendJson(405, ['ok' => false, 'error' => 'Method not allowed for action ' . $action]);
        return;
    }

    if ($action === 'upsert') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body) || !is_string($body['scene_id'] ?? null) || trim($body['scene_id']) === '') {
            $sendJson(400, ['ok' => false, 'error' => 'A valid scene_id is required.']);
            return;
        }
        $saved = $catalog->upsertOne($context, $body);
        $sendJson(200, ['ok' => true, 'scene' => $saved, 'stats' => $catalog->stats($context)]);
        return;
    }

    if ($action === 'delete') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        $sceneId = is_array($body) && is_string($body['scene_id'] ?? null) ? trim($body['scene_id']) : '';
        if ($sceneId === '') {
            $sendJson(400, ['ok' => false, 'error' => 'Missing scene_id.']);
            return;
        }
        $deleted = $catalog->deleteOne($context, $sceneId);
        $sendJson($deleted ? 200 : 404, ['ok' => $deleted, 'deleted' => $deleted, 'stats' => $catalog->stats($context)]);
        return;
    }

    if ($action === 'import_batch') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body) || !isset($body['scenes']) || !is_array($body['scenes'])) {
            $sendJson(400, ['ok' => false, 'error' => 'Expected JSON body with a scenes array.']);
            return;
        }
        if (count($body['scenes']) > 500) {
            $sendJson(413, ['ok' => false, 'error' => 'Batch exceeds 500 scenes; chunk smaller.']);
            return;
        }
        $overwrite = (bool) ($body['overwrite_custom'] ?? false);
        $counts = $catalog->upsertBatch($context, $body['scenes'], $overwrite);
        $sendJson(200, ['ok' => true] + $counts);
        return;
    }

    if ($action === 'upload') {
        $overwrite = filter_var($_POST['overwrite_custom'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
            $sendJson(400, ['ok' => false, 'error' => 'No file uploaded.']);
            return;
        }
        $file = $_FILES['file'];
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            $sendJson(400, ['ok' => false, 'error' => 'Upload failed (PHP error code ' . $err . ').']);
            return;
        }
        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $origName = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

        if ($ext === 'zip') {
            $records = SceneImportParser::parseZipFile($tmpPath);
        } elseif ($ext === 'csv') {
            $contents = (string) file_get_contents($tmpPath);
            $records = SceneImportParser::parseCsv($contents);
        } elseif ($ext === 'json') {
            $contents = (string) file_get_contents($tmpPath);
            $records = SceneImportParser::parseJsonPayload($contents, $origName);
        } else {
            $sendJson(400, ['ok' => false, 'error' => 'Supported upload formats: .json, .csv, .zip']);
            return;
        }

        if ($records === []) {
            $sendJson(400, ['ok' => false, 'error' => 'No valid scene entries found in ' . $origName]);
            return;
        }

        $totalInserted = 0;
        $totalUpdated = 0;
        $totalSkipped = 0;
        foreach (array_chunk($records, 200) as $chunk) {
            $res = $catalog->upsertBatch($context, $chunk, $overwrite);
            $totalInserted += $res['inserted'];
            $totalUpdated += $res['updated'];
            $totalSkipped += $res['skipped'];
        }

        $sendJson(200, [
            'ok' => true,
            'parsed' => count($records),
            'inserted' => $totalInserted,
            'updated' => $totalUpdated,
            'skipped' => $totalSkipped,
            'stats' => $catalog->stats($context),
        ]);
        return;
    }

    if ($action === 'fertility_prompts' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $sendJson(400, ['ok' => false, 'error' => 'Expected JSON body of prompt overrides.']);
            return;
        }
        $saved = $fertilityPrompts->save($context, $body);
        $sendJson(200, ['ok' => true, 'prompts' => $saved]);
        return;
    }

    if ($action === 'fertility_prompts_reset' && $method === 'POST') {
        $defaults = $fertilityPrompts->reset($context);
        $sendJson(200, ['ok' => true, 'prompts' => $defaults]);
        return;
    }

    if ($action === 'npc_save' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        $cid = is_array($body) ? (int) ($body['character_id'] ?? 0) : 0;
        if ($cid <= 0 || !is_array($body['profile'] ?? null)) {
            $sendJson(400, ['ok' => false, 'error' => 'Valid character_id and profile object required.']);
            return;
        }
        $data = $body['profile'];
        $data['source'] = 'user';
        $saved = $profileStore->save($context, $cid, $data, forceOverwriteUser: true);
        $sendJson(200, ['ok' => true, 'profile' => $saved]);
        return;
    }

    if ($action === 'npc_delete' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        $cid = is_array($body) ? (int) ($body['character_id'] ?? 0) : 0;
        if ($cid <= 0) {
            $sendJson(400, ['ok' => false, 'error' => 'Invalid character_id.']);
            return;
        }
        $deleted = $profileStore->delete($context, $cid);
        $sendJson(200, ['ok' => true, 'deleted' => $deleted]);
        return;
    }

    if ($action === 'npc_generate' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        $cid = is_array($body) ? (int) ($body['character_id'] ?? 0) : 0;
        $force = is_array($body) ? (bool) ($body['force'] ?? false) : false;
        $rawInt = is_array($body) ? ($body['intensity'] ?? null) : null;
        $intensity = (is_string($rawInt) || is_int($rawInt)) ? (string) $rawInt : null;
        if ($cid <= 0) {
            $sendJson(400, ['ok' => false, 'error' => 'Invalid character_id.']);
            return;
        }
        $res = $profileGenerator->generate($context, $cid, force: $force, intensity: $intensity);
        $sendJson($res['ok'] ? 200 : 400, $res);
        return;
    }

    if ($action === 'kink_tags_save' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $sendJson(400, ['ok' => false, 'error' => 'Expected JSON body with normal/secret arrays.']);
            return;
        }
        $sendJson(200, ['ok' => true, 'tag_banks' => $profileStore->saveTagBanks($context, $body)]);
        return;
    }

    if ($action === 'speak_style_save' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $sendJson(400, ['ok' => false, 'error' => 'Expected JSON body.']);
            return;
        }
        try {
            $saved = $styleStore->saveStyle($context, $body);
            $sendJson(200, ['ok' => true, 'style' => $saved, 'styles' => array_values($styleStore->all($context))]);
        } catch (\InvalidArgumentException $e) {
            $sendJson(400, ['ok' => false, 'error' => $e->getMessage()]);
        }
        return;
    }

    if ($action === 'speak_style_delete' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        $sid = is_array($body) ? trim((string) ($body['id'] ?? '')) : '';
        if ($sid === '') {
            $sendJson(400, ['ok' => false, 'error' => 'Missing style id.']);
            return;
        }
        $deleted = $styleStore->deleteStyle($context, $sid);
        $sendJson(200, ['ok' => true, 'deleted' => $deleted, 'styles' => array_values($styleStore->all($context))]);
        return;
    }

    if ($action === 'speak_styles_reset' && $method === 'POST') {
        $styles = $styleStore->resetAll($context);
        $sendJson(200, ['ok' => true, 'styles' => array_values($styles)]);
        return;
    }

    if ($action === 'skooma_prompts_save' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $sendJson(400, ['ok' => false, 'error' => 'Expected JSON body.']);
            return;
        }
        if (!empty($body['reset'])) {
            $saved = $skoomaPrompts->save($context, SkoomaPromptStore::defaults());
            $terms = $skoomaPrompts->saveMatchTerms($context, SkoomaPromptStore::defaultMatchTerms());
            $sendJson(200, ['ok' => true, 'prompts' => $saved, 'match_terms' => $terms]);
            return;
        }
        $promptsIn = is_array($body['prompts'] ?? null) ? $body['prompts'] : $body;
        $saved = $skoomaPrompts->save($context, $promptsIn);
        $terms = array_key_exists('match_terms', $body) && is_array($body['match_terms'])
            ? $skoomaPrompts->saveMatchTerms($context, $body['match_terms'])
            : $skoomaPrompts->getMatchTerms($context);
        $sendJson(200, ['ok' => true, 'prompts' => $saved, 'match_terms' => $terms]);
        return;
    }

    if ($action === 'skooma_actor_action' && $method === 'POST') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $sendJson(400, ['ok' => false, 'error' => 'Expected JSON body.']);
            return;
        }
        $op = strtolower(trim((string) ($body['op'] ?? 'set_stage')));
        $isPlayer = (bool) ($body['is_player'] ?? false);
        $cid = $isPlayer ? 0 : (int) ($body['character_id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ($isPlayer ? 'Player' : '')));
        if (!$isPlayer && $cid <= 0 && $name === '') {
            $sendJson(400, ['ok' => false, 'error' => 'Provide is_player=true or a valid character_id/name.']);
            return;
        }
        $tryFx = static function (int $npcId, string $idle, float $speed, bool $reset) use ($context): bool {
            if ($npcId <= 0 || !(bool) $context->setting('skooma_enabled') || !(bool) $context->setting('skooma_physical_fx_enabled')) {
                return false;
            }
            try {
                $context->game()->runAction($npcId, 'SkoomaFx', null, $reset ? 0.0 : 1.0, [
                    'idle' => $idle,
                    'speed_delta' => max(0.0, min(35.0, $speed)),
                    'reset' => $reset,
                ]);
                return true;
            } catch (Throwable) {
                return false;
            }
        };
        if ($op === 'sober') {
            $skoomaTracker->soberActor($context, $cid, $name, $isPlayer);
            if (!$isPlayer && $cid > 0) {
                $tryFx($cid, '', 0.0, true);
            }
            $sendJson(200, ['ok' => true, 'actors' => $skoomaTracker->allActors($context)]);
            return;
        }
        if ($op === 'sap_collapse') {
            $state = $skoomaTracker->triggerSapCollapse($context, $cid, $name, $isPlayer);
            if (!$isPlayer && $cid > 0) {
                try {
                    $context->game()->runAction($cid, 'SkoomaFx', null, 1.0, ['collapse' => true, 'rouse' => false]);
                } catch (Throwable) {}
            }
            $sendJson(200, ['ok' => true, 'state' => $state, 'actors' => $skoomaTracker->allActors($context)]);
            return;
        }
        if ($op === 'sap_rouse') {
            $state = $skoomaTracker->rouseSapActor($context, $cid, $name, $isPlayer);
            if (!$isPlayer && $cid > 0) {
                try {
                    $context->game()->runAction($cid, 'SkoomaFx', null, 1.0, ['collapse' => false, 'rouse' => true]);
                } catch (Throwable) {}
            }
            $sendJson(200, ['ok' => true, 'state' => $state, 'actors' => $skoomaTracker->allActors($context)]);
            return;
        }
        if ($op === 'give_bottle') {
            if ($isPlayer) {
                $sendJson(400, ['ok' => false, 'error' => 'give_bottle targets an NPC.']);
                return;
            }
            $itemLabel = trim((string) ($body['item_name'] ?? 'Skooma'));
            $state = $skoomaTracker->recordBottleReceived($context, $cid, $name, $itemLabel);
            $sendJson(200, ['ok' => true, 'state' => $state, 'actors' => $skoomaTracker->allActors($context)]);
            return;
        }
        if ($op === 'mark_stiffed') {
            if ($isPlayer) {
                $sendJson(400, ['ok' => false, 'error' => 'mark_stiffed targets an NPC.']);
                return;
            }
            $state = $skoomaTracker->markStiffedManual($context, $cid, $name);
            $sendJson(200, ['ok' => true, 'state' => $state, 'actors' => $skoomaTracker->allActors($context)]);
            return;
        }
        if ($op === 'test_idle') {
            if ($isPlayer || $cid <= 0) {
                $sendJson(400, ['ok' => false, 'error' => 'Provide a valid NPC character_id for test_idle.']);
                return;
            }
            $st = $skoomaTracker->getActorState($context, $cid, $name);
            $stage = $st !== null ? (int) ($st['stage'] ?? 1) : 1;
            $sap = $st !== null && !empty($st['sap_haze']);
            $idle = SkoomaTracker::pickStageIdle(max(1, $stage), $sap, false);
            $sent = $tryFx($cid, $idle, SkoomaTracker::speedDeltaForStage($stage, $context), false);
            $sendJson(200, ['ok' => true, 'sent' => $sent, 'idle' => $idle]);
            return;
        }
        if ($op === 'test_bark') {
            if ($isPlayer || $cid <= 0) {
                $sendJson(400, ['ok' => false, 'error' => 'Provide a valid NPC character_id for test_bark.']);
                return;
            }
            $sent = false;
            try {
                $context->game()->startTurn(
                    $cid,
                    'You are aching from skooma withdrawal right now. Mutter a sharp, desperate craving line or hint at wanting a bottle.',
                    ['length' => \Chim\Managers\PluginManager\Api\GameService::SHORT, 'max_words' => 28],
                );
                $sent = true;
            } catch (Throwable) {
                $sent = false;
            }
            $sendJson(200, ['ok' => true, 'sent' => $sent]);
            return;
        }
        if ($op === 'dose') {
            $itemName = trim((string) ($body['item_name'] ?? 'Skooma'));
            $classified = SkoomaPromptStore::classifyItem(
                $itemName,
                is_string($body['base_rid'] ?? null) ? $body['base_rid'] : null,
                is_string($body['base_plugin'] ?? null) ? $body['base_plugin'] : null,
                $skoomaPrompts->getMatchTerms($context),
            ) ?? ['kind' => 'skooma', 'label' => 'Skooma', 'potency' => 1, 'sap_haze' => false, 'mild' => false];
            $state = $skoomaTracker->recordDose($context, $cid, $name, $isPlayer, $classified);
            if (!$isPlayer && $cid > 0) {
                $idle = SkoomaTracker::pickStageIdle((int) $state['stage'], (bool) $state['sap_haze'], true);
                $tryFx($cid, $idle, SkoomaTracker::speedDeltaForStage((int) $state['stage'], $context), false);
            }
            $sendJson(200, ['ok' => true, 'state' => $state, 'actors' => $skoomaTracker->allActors($context)]);
            return;
        }
        $stage = (int) ($body['stage'] ?? 0);
        $substance = trim((string) ($body['substance'] ?? 'skooma'));
        $state = $skoomaTracker->setManualStage($context, $cid, $name, $isPlayer, $stage, $substance);
        if (!$isPlayer && $cid > 0) {
            $idle = SkoomaTracker::pickStageIdle((int) $state['stage'], (bool) $state['sap_haze'], false);
            $tryFx($cid, $idle, SkoomaTracker::speedDeltaForStage((int) $state['stage'], $context), $stage === 0);
        }
        $sendJson(200, ['ok' => true, 'state' => $state, 'actors' => $skoomaTracker->allActors($context)]);
        return;
    }

    if ($action === 'arousal_action') {
        $body = json_decode($web->body(), true) ?: [];
        $cid = (int) ($body['character_id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ''));
        $op = strtolower(trim((string) ($body['op'] ?? 'reset')));
        if ($cid <= 0 && $name === '') {
            $sendJson(400, ['ok' => false, 'error' => 'Missing character_id or name.']);
            return;
        }
        $level = $op === 'reset' ? 0 : (int) ($body['level'] ?? 0);
        $state = $arousalTracker->setLevel($context, $cid, $name, $level);
        $sendJson(200, ['ok' => true, 'arousal' => $state]);
        return;
    }

    if ($action === 'worker_action') {
        $body = json_decode($web->body(), true) ?: [];
        $cid = (int) ($body['character_id'] ?? 0);
        $name = trim((string) ($body['name'] ?? ''));
        $op = strtolower(trim((string) ($body['op'] ?? 'reset')));
        if ($cid <= 0 && $name === '') {
            $sendJson(400, ['ok' => false, 'error' => 'Missing character_id or name.']);
            return;
        }
        $profile = $cid > 0 ? ($profileStore->get($context, $cid) ?? []) : [];
        $window = max(120, min(3600, (int) $context->setting('worker_paid_window_seconds')));
        if ($op === 'waive') {
            $workerLedger->grantWaiver($context, $cid, $name, $window);
        } elseif ($op === 'pay_full') {
            $price = max(1, (int) ($profile['worker_price_gold'] ?? 150));
            $workerLedger->recordGoldReceived($context, $cid, $name, $price, $profile, null, false, $window, 0, 0, $tuningStore->getAll($context));
        } else {
            $workerLedger->resetActor($context, $cid, $name);
        }
        $sendJson(200, ['ok' => true, 'worker_ledger' => $workerLedger->getState($context, $cid, $name, $profile, null, false, $window, 0, $tuningStore->getAll($context))]);
        return;
    }

    if ($action === 'prompts_save') {
        $body = json_decode($web->body(), true) ?: [];
        $regUpdates = [];
        $fertUpdates = [];
        $skUpdates = [];
        if (isset($body['key']) && is_string($body['key'])) {
            $store = (string) ($body['store'] ?? 'registry');
            $val = (string) ($body['value'] ?? '');
            if ($store === 'fertility') {
                $fertUpdates[$body['key']] = $val;
            } elseif ($store === 'skooma') {
                $skUpdates[$body['key']] = $val;
            } else {
                $regUpdates[$body['key']] = $val;
            }
        }
        if (is_array($body['updates'] ?? null)) {
            foreach ($body['updates'] as $entry) {
                if (!is_array($entry) || !is_string($entry['key'] ?? null)) {
                    continue;
                }
                $store = (string) ($entry['store'] ?? 'registry');
                $val = (string) ($entry['value'] ?? '');
                if ($store === 'fertility') {
                    $fertUpdates[$entry['key']] = $val;
                } elseif ($store === 'skooma') {
                    $skUpdates[$entry['key']] = $val;
                } else {
                    $regUpdates[$entry['key']] = $val;
                }
            }
        }
        if ($regUpdates !== []) {
            $promptRegistry->saveOverrides($context, $regUpdates);
        }
        if ($fertUpdates !== []) {
            $merged = array_merge($fertilityPrompts->getAll($context), $fertUpdates);
            $fertilityPrompts->save($context, $merged);
        }
        if ($skUpdates !== []) {
            $merged = array_merge($skoomaPrompts->getAll($context), $skUpdates);
            $skoomaPrompts->save($context, $merged);
        }
        $sendJson(200, ['ok' => true, 'saved' => count($regUpdates) + count($fertUpdates) + count($skUpdates)]);
        return;
    }

    if ($action === 'prompts_reset') {
        $body = json_decode($web->body(), true) ?: [];
        $scope = strtolower(trim((string) ($body['scope'] ?? 'key')));
        $store = (string) ($body['store'] ?? 'registry');
        $key = (string) ($body['key'] ?? '');
        $category = (string) ($body['category'] ?? '');
        if ($scope === 'all') {
            $promptRegistry->resetAll($context);
            $fertilityPrompts->save($context, FertilityPromptStore::defaults());
            $skoomaPrompts->save($context, SkoomaPromptStore::defaults());
        } elseif ($scope === 'category') {
            if ($category === 'fertility') {
                $fertilityPrompts->save($context, FertilityPromptStore::defaults());
            } elseif ($category === 'skooma') {
                $skoomaPrompts->save($context, SkoomaPromptStore::defaults());
            } else {
                $promptRegistry->resetCategory($context, $category);
            }
        } elseif ($key !== '') {
            if ($store === 'fertility') {
                $defs = FertilityPromptStore::defaults();
                if (isset($defs[$key])) {
                    $fertilityPrompts->save($context, array_merge($fertilityPrompts->getAll($context), [$key => $defs[$key]]));
                }
            } elseif ($store === 'skooma') {
                $defs = SkoomaPromptStore::defaults();
                if (isset($defs[$key])) {
                    $skoomaPrompts->save($context, array_merge($skoomaPrompts->getAll($context), [$key => $defs[$key]]));
                }
            } else {
                $promptRegistry->resetKey($context, $key);
            }
        }
        $sendJson(200, ['ok' => true]);
        return;
    }

    if ($action === 'tuning_save') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true);
        if (!is_array($body)) {
            $sendJson(400, ['ok' => false, 'error' => 'Invalid JSON body.']);
            return;
        }
        $updates = is_array($body['updates'] ?? null) ? $body['updates'] : $body;
        $overrides = $tuningStore->saveOverrides($context, $updates);
        $sendJson(200, ['ok' => true, 'overrides' => $overrides, 'saved' => count($updates)]);
        return;
    }

    if ($action === 'tuning_reset') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true) ?: [];
        $scope = strtolower(trim((string) ($body['scope'] ?? 'key')));
        $key = trim((string) ($body['key'] ?? ''));
        $category = trim((string) ($body['category'] ?? ''));
        if ($scope === 'all') {
            $tuningStore->resetAll($context);
        } elseif ($scope === 'category' && $category !== '') {
            $tuningStore->resetCategory($context, $category);
        } elseif ($key !== '') {
            $tuningStore->resetKey($context, $key);
        }
        $sendJson(200, ['ok' => true, 'overrides' => $tuningStore->getOverrides($context)]);
        return;
    }

    if ($action === 'gate_simulate') {
        $raw = (string) $web->request->getBody();
        if ($raw === '') {
            $raw = (string) file_get_contents('php://input');
        }
        $body = json_decode($raw, true) ?: [];
        $tuning = $tuningStore->getAll($context);
        $thresholds = SharmatAction::readThresholds($context);
        $vector = is_array($body['vector'] ?? null) ? $body['vector'] : [
            'Love' => 0, 'Affection' => 0, 'Desire' => 0, 'Trust' => 0,
            'Distrust' => 0, 'Resentment' => 0, 'Fear' => 0, 'Hate' => 0, 'Contempt' => 0,
        ];
        foreach ($vector as $vk => $vv) {
            $vector[$vk] = is_numeric($vv) ? max(0, min(100, (int) $vv)) : 0;
        }
        $profile = is_array($body['profile'] ?? null) ? $body['profile'] : [];
        $inScene = !empty($body['in_scene']);
        $arousal = max(0, min(100, (int) ($body['arousal'] ?? 0)));
        $witnessCount = max(0, (int) ($body['witnesses'] ?? 0));
        $skoomaStage = max(0, min(3, (int) ($body['skooma_stage'] ?? 0)));
        $bargainBlocked = !empty($body['bargain_blocked']);
        $workerPaid = !empty($body['worker_paid']);
        $actorName = is_string($body['actor_name'] ?? null) && trim($body['actor_name']) !== ''
            ? trim($body['actor_name'])
            : 'Test NPC';

        $results = [];
        $sampleEff = null;
        foreach (ActionCatalog::metadataForSimulator() as $meta) {
            $name = $meta['name'];
            $cat = $meta['category'];
            if ($meta['in_scene_only'] && !$inScene) {
                $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Only available during an active OStim scene.'];
                continue;
            }
            if ($meta['out_of_scene_only'] && $inScene) {
                $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Hidden while already inside an active OStim scene.'];
                continue;
            }
            if ($meta['is_direction'] && !(bool) $context->setting('allow_in_scene_direction')) {
                $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'In-scene direction setting is disabled.'];
                continue;
            }
            if ($name === 'GiveFreeService') {
                if (empty($profile['is_worker'])) {
                    $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Only offered to adult worker NPCs.'];
                    continue;
                }
                if ($workerPaid) {
                    $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Session is already paid or waived.'];
                    continue;
                }
                $warmth = max((int) ($vector['Affection'] ?? 0), (int) ($vector['Love'] ?? 0));
                $waiveMin = (int) ($tuning['worker_waive_min_warmth'] ?? 65);
                $enabled = !empty($tuning['enable_action_GiveFreeService']);
                $ok = $enabled && ($warmth >= $waiveMin || !empty($thresholds['open_mode']));
                $results[] = [
                    'action' => $name,
                    'category' => $cat,
                    'allowed' => $ok,
                    'reason' => !$enabled
                        ? 'Action disabled in Gates & Rules.'
                        : ($ok ? "Meets waiver warmth ({$warmth} >= {$waiveMin})." : "Needs Love/Affection >= {$waiveMin} (current {$warmth})."),
                ];
                continue;
            }
            if ($name === 'QuitProstitution') {
                if (empty($profile['is_worker'])) {
                    $results[] = ['action' => $name, 'category' => $cat, 'allowed' => false, 'reason' => 'Only offered to adult worker NPCs.'];
                    continue;
                }
                $love = (int) ($vector['Love'] ?? 0);
                $aff = (int) ($vector['Affection'] ?? 0);
                $quitLove = (int) ($tuning['worker_quit_min_love'] ?? 80);
                $quitAff = (int) ($tuning['worker_quit_min_affection'] ?? 75);
                $enabled = !empty($tuning['enable_action_QuitProstitution']);
                $ok = $enabled && $love >= $quitLove && $aff >= $quitAff;
                $results[] = [
                    'action' => $name,
                    'category' => $cat,
                    'allowed' => $ok,
                    'reason' => !$enabled
                        ? 'Action disabled in Gates & Rules.'
                        : ($ok ? "Meets quit thresholds (Love {$love} >= {$quitLove}, Affection {$aff} >= {$quitAff})." : "Needs Love >= {$quitLove} and Affection >= {$quitAff}."),
                ];
                continue;
            }
            $exp = SentimentGate::explain(
                $cat, $actorName, $vector, $thresholds, $profile, $name,
                $skoomaStage, $bargainBlocked, $arousal, $witnessCount, !$workerPaid, $tuning,
            );
            $sampleEff ??= $exp['effective'];
            $results[] = [
                'action' => $name,
                'category' => $cat,
                'allowed' => $exp['allowed'],
                'reason' => $exp['reason'],
            ];
        }
        $activeInjections = [];
        foreach (TuningStore::schema() as $tk => $tmeta) {
            if ($tmeta['category'] === 'injections' && $tmeta['type'] === 'bool') {
                $activeInjections[] = ['key' => $tk, 'label' => $tmeta['label'], 'enabled' => (bool) ($tuning[$tk] ?? true)];
            }
        }
        $sendJson(200, [
            'ok' => true,
            'effective' => $sampleEff,
            'results' => $results,
            'injections' => $activeInjections,
        ]);
        return;
    }

    if ($action === 'physical_clear') {
        $body = json_decode((string) ($web->body() ?: file_get_contents('php://input')), true) ?? [];
        $target = strtolower(trim((string) ($body['target'] ?? 'all')));
        if ($target === 'contacts' || $target === 'all') {
            $contactTracker->clearAll($context);
        }
        if ($target === 'devices' || $target === 'all') {
            $deviceTracker->clearAll($context);
        }
        if ($target === 'defeats' || $target === 'all') {
            $defeatTracker->clearAll($context);
        }
        $sendJson(200, ['ok' => true, 'cleared' => $target]);
        return;
    }

    if ($action === 'worker_wake') {
        $body = json_decode((string) ($web->body() ?: file_get_contents('php://input')), true) ?? [];
        $name = trim((string) ($body['name'] ?? ''));
        if (!in_array($name, [ProfileBackfillWorker::NAME, SceneDescriptionWorker::NAME], true)) {
            $sendJson(400, ['ok' => false, 'error' => 'Unknown worker name.']);
            return;
        }
        $sendJson(200, ['ok' => true, 'worker' => $name, 'woken' => $context->wakeWorker($name)]);
        return;
    }

    if ($action === 'worker_run') {
        $body = json_decode((string) ($web->body() ?: file_get_contents('php://input')), true) ?? [];
        $name = trim((string) ($body['name'] ?? ''));
        $maxUnits = max(1, min(10, (int) ($body['max_units'] ?? 3)));
        $worker = match ($name) {
            ProfileBackfillWorker::NAME => $profileWorker,
            SceneDescriptionWorker::NAME => $sceneDescWorker,
            default => null,
        };
        if ($worker === null) {
            $sendJson(400, ['ok' => false, 'error' => 'Unknown worker name.']);
            return;
        }
        $t0 = hrtime(true);
        $report = $worker->run(new WorkerLimits($maxUnits, 30, null));
        $sendJson(200, ['ok' => true, 'report' => $report->toArray((int) round((hrtime(true) - $t0) / 1e6))]);
        return;
    }

    if ($action === 'scene_generate') {
        $body = json_decode((string) ($web->body() ?: file_get_contents('php://input')), true) ?? [];
        $sceneId = is_string($body['scene_id'] ?? null) ? trim($body['scene_id']) : '';
        if ($sceneId !== '') {
            $res = $sceneDescGenerator->generateOne($context, $sceneId, !empty($body['force']));
            $sendJson(!empty($res['ok']) ? 200 : 400, $res);
            return;
        }
        $limit = max(1, min(10, (int) ($body['limit'] ?? 5)));
        $sendJson(200, ['ok' => true] + $sceneDescGenerator->generateBatch($context, $limit));
        return;
    }

    if ($action === 'history_clear') {
        $historyLog->clearAll($context);
        $sendJson(200, ['ok' => true, 'cleared' => true]);
        return;
    }

    if ($action === 'import_customizations') {
        $body = json_decode($web->body(), true);
        if (!is_array($body)) {
            $sendJson(400, ['ok' => false, 'error' => 'Invalid JSON preset file.']);
            return;
        }
        $counts = ['prompts' => 0, 'tuning' => 0, 'fertility' => 0, 'skooma' => 0, 'styles' => 0, 'tag_banks' => 0];
        if (is_array($body['prompt_overrides'] ?? null)) {
            $counts['prompts'] = count($promptRegistry->saveOverrides($context, $body['prompt_overrides']));
        }
        if (is_array($body['tuning_overrides'] ?? null)) {
            $counts['tuning'] = count($tuningStore->saveOverrides($context, $body['tuning_overrides']));
        }
        if (is_array($body['fertility_prompts'] ?? null)) {
            $fertilityPrompts->save($context, $body['fertility_prompts']);
            $counts['fertility'] = count($body['fertility_prompts']);
        }
        if (is_array($body['skooma_prompts'] ?? null)) {
            $skoomaPrompts->save($context, $body['skooma_prompts']);
            $counts['skooma'] = count($body['skooma_prompts']);
        }
        if (is_array($body['skooma_match_terms'] ?? null)) {
            $skoomaPrompts->saveMatchTerms($context, $body['skooma_match_terms']);
        }
        if (is_array($body['speak_styles'] ?? null)) {
            foreach ($body['speak_styles'] as $style) {
                if (is_array($style) && !empty($style['id'])) {
                    $styleStore->saveStyle($context, $style);
                    $counts['styles']++;
                }
            }
        }
        if (is_array($body['tag_banks'] ?? null)) {
            $profileStore->saveTagBanks($context, $body['tag_banks']);
            $counts['tag_banks'] = 1;
        }
        $sendJson(200, ['ok' => true, 'imported' => $counts]);
        return;
    }

    $sendJson(404, ['ok' => false, 'error' => 'Unknown action: ' . $action]);
} catch (Throwable $e) {
    $sendJson(500, ['ok' => false, 'error' => $e->getMessage()]);
}
