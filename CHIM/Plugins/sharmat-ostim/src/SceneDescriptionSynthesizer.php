<?php

/**
 * Normalizes raw OStim Standalone scene JSON into structured records and synthesizes
 * natural-language descriptions with {actor0}..{actor4} placeholders.
 *
 * Pure PHP, zero third-party prose bundled.
 */
declare(strict_types=1);

namespace SharmatOStim;

final class SceneDescriptionSynthesizer
{
    /** @var array<string, string> */
    private const ACTION_TEMPLATES = [
        // Penetrative
        'vaginalsex' => '{actor} is having vaginal sex with {target}',
        'analsex' => '{actor} is having anal sex with {target}',
        'doublepenetration' => '{actor} and {performer} are double penetrating {target}',
        'tribbing' => '{actor} and {target} are grinding together intimately',
        'scissoring' => '{actor} and {target} are scissoring together',
        'analtoying' => '{actor} is using a toy on {target}\'s rear',
        'vaginaltoying' => '{actor} is using a toy on {target}',
        'analfisting' => '{actor} is penetrating {target}\'s rear with their hand',
        'vaginalfisting' => '{actor} is penetrating {target} with their hand',
        'analtailsex' => '{actor} is having anal tail sex with {target}',

        // Oral
        'blowjob' => '{actor} is performing oral sex on {target}',
        'deepthroat' => '{actor} is deepthroating {target}',
        'facefuck' => '{target} is thrusting into {actor}\'s mouth',
        'cunnilingus' => '{actor} is performing oral sex on {target}',
        'analingus' => '{actor} is licking {target}\'s rear',
        'anallicking' => '{actor} is licking {target}\'s rear',
        'rimjob' => '{actor} is licking {target}\'s rear',
        'sixtynine' => '{actor} and {target} are in a sixty-nine position',
        'facesitting' => '{actor} is sitting on {target}\'s face',
        'lickingpenis' => '{actor} is licking {target}',
        'lickingtesticles' => '{actor} is licking between {target}\'s legs',
        'lickingvagina' => '{actor} is performing oral sex on {target}',
        'lickingnipples' => '{actor} is licking {target}\'s nipples',
        'suckingnipples' => '{actor} is sucking {target}\'s nipples',
        'licking' => '{actor} is licking {target}',

        // Manual
        'handjob' => '{actor} is stroking {target} by hand',
        'fingering' => '{actor} is fingering {target}',
        'vaginalfingering' => '{actor} is fingering {target}',
        'analfingering' => '{actor} is fingering {target}\'s rear',
        'rubbingclitoris' => '{actor} is stimulating {target} by hand',
        'masturbation' => '{actor} is touching themselves',
        'femalemasturbation' => '{actor} is touching herself',
        'malemasturbation' => '{actor} is stroking himself',
        'gropingbreast' => '{actor} is groping {target}\'s chest',
        'breastgroping' => '{actor} is groping {target}\'s chest',
        'breastsucking' => '{actor} is sucking {target}\'s breasts',
        'gropingass' => '{actor} is groping {target}\'s rear',
        'assgroping' => '{actor} is groping {target}\'s rear',
        'massage' => '{actor} is massaging {target}',
        'rubbing' => '{actor} is rubbing against {target}',

        // Body-part play
        'boobjob' => '{actor} is stimulating {target} between their breasts',
        'titfuck' => '{actor} is stimulating {target} between their breasts',
        'breastsliding' => '{actor} is sliding their chest against {target}',
        'breastsmothering' => '{actor} is smothering {target}\'s face against their chest',
        'footjob' => '{actor} is using their feet on {target}',
        'thighjob' => '{actor} is pressing {target} between their thighs',
        'buttjob' => '{actor} is grinding their rear against {target}',
        'assjob' => '{actor} is grinding their rear against {target}',
        'buttsmothering' => '{actor} is sitting against {target}\'s face',
        'grinding' => '{actor} is grinding against {target}',

        // Affection / romance
        'kissing' => '{actor} and {target} are kissing',
        'frenchkissing' => '{actor} and {target} are deeply kissing',
        'neckkissing' => '{actor} is kissing {target}\'s neck',
        'kissingcheek' => '{actor} is kissing {target}\'s cheek',
        'kissinghand' => '{actor} is kissing {target}\'s hand',
        'kissingfoot' => '{actor} is kissing {target}\'s foot',
        'cuddling' => '{actor} and {target} are cuddling',
        'hugging' => '{actor} and {target} are embracing',
        'holdinghand' => '{actor} and {target} are holding hands',
        'holdinghands' => '{actor} and {target} are holding hands',
        'spooning' => '{actor} and {target} are spooning closely',
        'headpat' => '{actor} is stroking {target}\'s head',

        // Dominant / impact / kink
        'spanking' => '{actor} is spanking {target}',
        'breastslapping' => '{actor} is slapping {target}\'s chest',
        'choking' => '{actor} has a hand around {target}\'s throat',
        'hairpulling' => '{actor} is pulling {target}\'s hair',
        'faceslapping' => '{actor} is slapping {target}\'s face',
        'pinning' => '{actor} is pinning {target} in place',
        'restraining' => '{actor} is holding {target} still',
        'bathing' => '{actor} and {target} are bathing together',

        // Generic / idle
        'foreplay' => '{actor} and {target} are engaged in foreplay',
        'idle' => '{actor} and {target} are standing close together',
        'dancing' => '{actor} and {target} are dancing closely',
    ];

    /** @var array<string, string> */
    private const POSITION_LABELS = [
        'reversecowgirl' => 'in a reverse cowgirl position',
        'doggystyle' => 'from behind',
        'missionary' => 'in a missionary position',
        'cowgirl' => 'in a cowgirl position',
        'spooning' => 'in a spooning position',
        'prone' => 'prone',
        'sixtynine' => 'in a sixty-nine position',
        'allfours' => 'on all fours',
        'bendover' => 'bent over',
        'facingaway' => 'facing away',
        'lyingback' => 'lying back',
        'lyingfront' => 'lying on their front',
        'lyingside' => 'lying on their side',
        'kneeling' => 'kneeling',
        'squatting' => 'squatting',
        'sitting' => 'sitting',
        'standing' => 'standing',
        'suspended' => 'suspended',
        'ontop' => 'on top',
        'onbottom' => 'underneath',
        'doggy' => 'from behind',
    ];

    /** @var array<string, string> */
    private const FURNITURE_LABELS = [
        'bed' => 'on a bed',
        'doublebed' => 'on a bed',
        'singlebed' => 'on a bed',
        'bedroll' => 'on a bedroll',
        'chair' => 'on a chair',
        'throne' => 'on a throne',
        'bench' => 'on a bench',
        'table' => 'on a table',
        'wall' => 'against a wall',
        'bar' => 'against a bar',
        'counter' => 'against a counter',
        'pillory' => 'at a pillory',
        'shelf' => 'against a shelf',
        'barrel' => 'over a barrel',
    ];

    /**
     * Converts a decoded raw OStim scene JSON document into a normalized scene record.
     *
     * @param array<string, mixed> $decoded
     * @return array<string, mixed>
     */
    public static function normalizeOStimJson(string $sceneId, array $decoded): array
    {
        $cleanId = self::cleanText($sceneId, 160);
        $name = self::cleanText((string) ($decoded['name'] ?? ''), 160);
        $modpack = self::cleanText((string) ($decoded['modpack'] ?? ''), 120);
        $furniture = self::cleanText((string) ($decoded['furniture'] ?? ''), 64);
        if (strtolower($furniture) === 'none') {
            $furniture = '';
        }

        $actors = [];
        $rawActors = is_array($decoded['actors'] ?? null) ? $decoded['actors'] : [];
        foreach ($rawActors as $actor) {
            if (!is_array($actor)) {
                continue;
            }
            $entry = [];
            if (is_string($actor['intendedSex'] ?? null) && trim($actor['intendedSex']) !== '') {
                $entry['intendedSex'] = strtolower(trim($actor['intendedSex']));
            }
            $actorTags = self::cleanStringList($actor['tags'] ?? [], 20);
            if ($actorTags !== []) {
                $entry['tags'] = $actorTags;
            }
            $actors[] = $entry;
        }

        $actorCount = count($actors);
        if ($actorCount === 0 && is_numeric($decoded['actorCount'] ?? null)) {
            $actorCount = max(0, min(10, (int) $decoded['actorCount']));
        }

        $actions = [];
        $rawActions = is_array($decoded['actions'] ?? null) ? $decoded['actions'] : [];
        foreach ($rawActions as $act) {
            if (!is_array($act)) {
                continue;
            }
            $type = strtolower(trim((string) ($act['type'] ?? '')));
            if ($type === '') {
                continue;
            }
            $item = [
                'type' => substr($type, 0, 64),
                'actor' => is_numeric($act['actor'] ?? null) ? max(0, min(9, (int) $act['actor'])) : 0,
            ];
            if (is_numeric($act['target'] ?? null)) {
                $item['target'] = max(0, min(9, (int) $act['target']));
            }
            if (is_numeric($act['performer'] ?? null)) {
                $item['performer'] = max(0, min(9, (int) $act['performer']));
            }
            $actions[] = $item;
            if (count($actions) >= 16) {
                break;
            }
        }

        $tags = self::cleanStringList($decoded['tags'] ?? [], 32);

        $record = [
            'scene_id' => $cleanId,
            'name' => $name,
            'modpack' => $modpack,
            'furniture' => $furniture,
            'actor_count' => $actorCount,
            'actions' => $actions,
            'tags' => $tags,
            'actors' => $actors,
            'source' => 'imported_ostim',
        ];
        $record['description'] = self::synthesize($record);

        return $record;
    }

    /**
     * Produces natural-language prose using {actor0}..{actor4} placeholders from scene metadata.
     *
     * @param array<string, mixed> $record
     */
    public static function synthesize(array $record): string
    {
        $actorCount = max(0, (int) ($record['actor_count'] ?? 0));
        $actors = is_array($record['actors'] ?? null) ? $record['actors'] : [];
        if ($actorCount === 0 && $actors !== []) {
            $actorCount = count($actors);
        }

        $actions = is_array($record['actions'] ?? null) ? $record['actions'] : [];
        $tags = array_map('strtolower', is_array($record['tags'] ?? null) ? array_filter($record['tags'], 'is_string') : []);
        $furniture = strtolower(trim((string) ($record['furniture'] ?? '')));
        $name = trim((string) ($record['name'] ?? ''));

        $clauses = [];
        $seenClauses = [];
        foreach ($actions as $act) {
            if (!is_array($act)) {
                continue;
            }
            $type = strtolower(trim((string) ($act['type'] ?? '')));
            if ($type === '') {
                continue;
            }
            $aIdx = max(0, (int) ($act['actor'] ?? 0));
            $tIdx = isset($act['target']) ? max(0, (int) $act['target']) : ($actorCount >= 2 ? ($aIdx === 0 ? 1 : 0) : $aIdx);
            $pIdx = isset($act['performer']) ? max(0, (int) $act['performer']) : ($aIdx === 0 && $actorCount >= 3 ? 2 : $aIdx);

            $aTok = '{actor' . $aIdx . '}';
            $tTok = '{actor' . $tIdx . '}';
            $pTok = '{actor' . $pIdx . '}';

            $template = self::ACTION_TEMPLATES[$type] ?? null;
            if ($template !== null) {
                $clause = str_replace(['{actor}', '{target}', '{performer}'], [$aTok, $tTok, $pTok], $template);
                if ($aIdx === $tIdx && str_contains($template, '{target}') && !in_array($type, ['masturbation', 'femalemasturbation', 'malemasturbation'], true)) {
                    $clause = "{$aTok} is performing " . self::humanizeToken($type);
                }
            } else {
                $label = self::humanizeToken($type);
                $clause = $aIdx !== $tIdx
                    ? "{$aTok} is performing {$label} with {$tTok}"
                    : "{$aTok} is performing {$label}";
            }

            $key = strtolower($clause);
            if (!isset($seenClauses[$key])) {
                $seenClauses[$key] = true;
                $clauses[] = $clause;
            }
            if (count($clauses) >= 3) {
                break;
            }
        }

        // Fall back to tags/name when an OStim scene has no explicit action list (e.g., hubs/intro/poses).
        if ($clauses === []) {
            $subjects = self::subjectList($actorCount);
            if (in_array('intro', $tags, true) || in_array('idle', $tags, true)) {
                $clauses[] = $actorCount === 1
                    ? "{$subjects} is standing ready"
                    : "{$subjects} are positioned close together";
            } elseif ($name !== '') {
                $clauses[] = $actorCount === 1
                    ? "{$subjects} is in the {$name} pose"
                    : "{$subjects} are in the {$name} position";
            } else {
                $clauses[] = $actorCount === 1
                    ? "{$subjects} is in an intimate solo pose"
                    : "{$subjects} are in an intimate scene together";
            }
        }

        $sentence = self::joinClauses($clauses);

        // Append position context from scene tags (if not already stated in the action clause).
        $positionNotes = [];
        foreach ($tags as $tag) {
            if (isset(self::POSITION_LABELS[$tag])) {
                $pos = self::POSITION_LABELS[$tag];
                if (!str_contains(strtolower($sentence), $pos) && !in_array($pos, $positionNotes, true)) {
                    $positionNotes[] = $pos;
                }
                if (count($positionNotes) >= 2) {
                    break;
                }
            }
        }
        // Fallback to per-actor posture tags if no scene-level position tag matched.
        if ($positionNotes === [] && $actors !== []) {
            $postures = [];
            foreach ($actors as $idx => $actor) {
                if (!is_array($actor) || !is_array($actor['tags'] ?? null)) {
                    continue;
                }
                foreach ($actor['tags'] as $atag) {
                    if (!is_string($atag)) {
                        continue;
                    }
                    $low = strtolower(trim($atag));
                    if (isset(self::POSITION_LABELS[$low])) {
                        $postures[] = '{actor' . $idx . '} ' . self::POSITION_LABELS[$low];
                        break;
                    }
                }
                if (count($postures) >= 2) {
                    break;
                }
            }
            if ($postures !== []) {
                $sentence .= ' (' . implode(', ', $postures) . ')';
            }
        } elseif ($positionNotes !== []) {
            $sentence .= ' ' . implode(', ', $positionNotes);
        }

        if ($furniture !== '' && $furniture !== 'none') {
            $furnPhrase = self::FURNITURE_LABELS[$furniture] ?? "on {$furniture}";
            if (!str_contains(strtolower($sentence), strtolower($furnPhrase))) {
                $sentence .= ' ' . $furnPhrase;
            }
        }

        $sentence = rtrim(trim($sentence), '.');
        return $sentence !== '' ? $sentence . '.' : '';
    }

    /**
     * Replaces {actor0}..{actor4} placeholders (case-insensitive) with real actor display names.
     *
     * @param list<string> $orderedActorNames
     */
    public static function renderPlaceholders(string $template, array $orderedActorNames): string
    {
        $text = trim($template);
        if ($text === '') {
            return '';
        }

        $rendered = preg_replace_callback(
            '/\{actor(\d+)\}/i',
            static function (array $matches) use ($orderedActorNames): string {
                $idx = (int) $matches[1];
                $name = $orderedActorNames[$idx] ?? null;
                if (is_string($name) && trim($name) !== '') {
                    return trim($name);
                }
                return 'partner ' . ($idx + 1);
            },
            $text
        );

        return trim((string) ($rendered ?? $text));
    }

    private static function subjectList(int $actorCount): string
    {
        if ($actorCount <= 1) {
            return '{actor0}';
        }
        $tokens = [];
        $capped = min($actorCount, 5);
        for ($i = 0; $i < $capped; $i++) {
            $tokens[] = '{actor' . $i . '}';
        }
        return self::joinClauses($tokens);
    }

    /**
     * @param list<string> $parts
     */
    private static function joinClauses(array $parts): string
    {
        $count = count($parts);
        if ($count === 0) {
            return '';
        }
        if ($count === 1) {
            return $parts[0];
        }
        if ($count === 2) {
            return $parts[0] . ' and ' . $parts[1];
        }
        $last = array_pop($parts);
        return implode(', ', $parts) . ', and ' . $last;
    }

    private static function humanizeToken(string $token): string
    {
        $spaced = preg_replace('/([a-z])([A-Z])/', '$1 $2', $token) ?? $token;
        return trim(str_replace(['_', '-'], ' ', strtolower($spaced)));
    }

    /**
     * @return list<string>
     */
    private static function cleanStringList(mixed $raw, int $maxItems): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $item) {
            if (!is_string($item)) {
                continue;
            }
            $clean = strtolower(trim($item));
            if ($clean !== '' && !in_array($clean, $out, true)) {
                $out[] = substr($clean, 0, 64);
            }
            if (count($out) >= $maxItems) {
                break;
            }
        }
        return $out;
    }

    private static function cleanText(string $value, int $maxBytes): string
    {
        $trimmed = trim(preg_replace('/\s+/', ' ', $value) ?? $value);
        return strlen($trimmed) <= $maxBytes ? $trimmed : mb_strcut($trimmed, 0, $maxBytes, 'UTF-8');
    }
}
