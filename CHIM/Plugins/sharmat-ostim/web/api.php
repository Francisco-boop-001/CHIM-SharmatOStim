<?php

/**
 * JSON endpoint for the CHIM 4 "OStim Scenes" management page.
 * Served at /ui/plugin/sharmat-ostim/web/api.php by CHIM's PluginWebFolder.
 */
declare(strict_types=1);

use SharmatOStim\FertilityLineageReader;
use SharmatOStim\FertilityPromptStore;
use SharmatOStim\FertilityTracker;
use SharmatOStim\SceneCatalog;
use SharmatOStim\SceneImportParser;

$catalog = new SceneCatalog();
$fertilityTracker = new FertilityTracker();
$fertilityPrompts = new FertilityPromptStore();
$lineageReader = new FertilityLineageReader();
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

    $sendJson(404, ['ok' => false, 'error' => 'Unknown action: ' . $action]);
} catch (Throwable $e) {
    $sendJson(500, ['ok' => false, 'error' => $e->getMessage()]);
}
