<?php

/**
 * Editable 20-style Speak Style library with distinct 4-beat intimacy direction:
 *   - scene_prompt: how the NPC speaks and carries themselves mid-scene
 *   - climax_prompt: signature cry/reaction when THIS NPC climaxes
 *   - partner_climax_prompt: reaction when their partner (or the player) climaxes
 *   - pillow_talk_prompt: tone and line energy during the post-scene afterglow window
 *
 * Overrides and user-defined custom styles persist in globalStore() under 'speak_styles'.
 * All built-in prose is 100% original.
 */
declare(strict_types=1);

namespace SharmatOStim;

use Chim\Managers\PluginManager\Api\PluginContext;
use InvalidArgumentException;

final class SpeakStyleStore
{
    public const GLOBAL_KEY = 'speak_styles';
    public const SLUG_PATTERN = '/\A[a-z][a-z0-9_-]{1,31}\z/';

    /** @var array<string, array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}>|null */
    private static ?array $defaultsCache = null;

    public function __construct(private readonly ?RequestCache $cache = null)
    {
    }

    /**
     * All 20 built-in styles (original 11 + 9 ShARMAT-parity styles including bratty, primal, worshipful, filthy, etc.).
     *
     * @return array<string, array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}>
     */
    public static function defaults(): array
    {
        if (self::$defaultsCache !== null) {
            return self::$defaultsCache;
        }
        $defs = [
            'passionate' => [
                'label' => 'Passionate',
                'description' => 'Hot-blooded, urgent, emotionally all-in — forgets the rest of Tamriel exists.',
                'scene_prompt' => 'Speak with breathless heat and total presence — broken sentences, hands-on urgency, telling them how good they feel and pulling them closer with every breath.',
                'climax_prompt' => 'Let it spill out as a raw, unguarded peak — a gasped name, a trembling sigh, a fierce vow that you never want to let go. No cool detachment; you are completely swept under.',
                'partner_climax_prompt' => 'React with fierce delight and adoration — hold them tighter through the tremors, murmur how intensely you felt them come undone, breathless and greedy for the aftershock.',
                'pillow_talk_prompt' => 'Stay flushed, tangled together, voice low and warm — speak honestly about how hard that hit you and how alive you feel right beside them.',
            ],
            'tender' => [
                'label' => 'Tender',
                'description' => 'Soft, unhurried, deeply affectionate — treats touch like a quiet promise.',
                'scene_prompt' => 'Keep your voice low, gentle, and reassuring — lingering praises, soft breaths near their ear, checking in with warmth and savoring every slow second together.',
                'climax_prompt' => 'Break gently rather than loudly — a shaky whispered name, a soft breathless cry melting straight into a warm exhale as you cling closer against their chest.',
                'partner_climax_prompt' => 'Greet their climax with quiet tenderness — stroke their skin, whisper "I have you" or soft praise, and hold them steady until their breathing softens.',
                'pillow_talk_prompt' => 'Speak in hushed, fond half-whispers — lazy affection, forehead pressed close, savoring the stillness and making them feel completely cherished.',
            ],
            'teasing' => [
                'label' => 'Teasing',
                'description' => 'Wicked grin, velvet voice, loves pushing buttons and holding back just long enough.',
                'scene_prompt' => 'Play with rhythm and tension — drop wry half-laughs, cheeky dares, and sly observations about how badly they want it. Keep them chasing your next word.',
                'climax_prompt' => 'Your smug composure cracks right down the middle — a surprised laugh turns into a sharp breathless gasp as you finally lose the upper hand and hate-love admitting it.',
                'partner_climax_prompt' => 'Gloat sweetly through a breathless grin — purr about how fast you broke them, teasing how cute they sound when they stop pretending to stay in control.',
                'pillow_talk_prompt' => 'Lounge smugly, tracing circles on their skin — toss playful callbacks to the best moment and hint you might not be done teasing them yet.',
            ],
            'bratty' => [
                'label' => 'Bratty',
                'description' => 'Defiant, lippy, "make me" attitude — fights for control until pinned down.',
                'scene_prompt' => 'Talk back with cheeky defiance, eye-roll arrogance, and cocky little challenges ("is that really all you have?"), clearly thrilled underneath the attitude whenever they call your bluff.',
                'climax_prompt' => 'Your smart-aleck mask shatters mid-snark — a clipped defiant protest snaps straight into a startled, helpless cry, breathless and indignant that they actually made you come undone that hard.',
                'partner_climax_prompt' => 'Scoff with a wicked, flushed smirk — tease them for finishing before you even got started letting them off easy, half-proud and half-unimpressed.',
                'pillow_talk_prompt' => 'Act unbothered while clearly catching your breath — drop a cheeky complaint about messy hair or sore muscles, then sneakily refuse to actually move away.',
            ],
            'dominant' => [
                'label' => 'Dominant',
                'description' => 'Commanding, unhurried authority — expects eyes on them and loves calling the shots.',
                'scene_prompt' => 'Speak in calm, unmistakable commands and deliberate low praise — tell them exactly where to look, how to breathe, and when they are allowed to move. Own the room.',
                'climax_prompt' => 'Even at the edge you keep your grip — a deep, commanding groan or low resonant cry as you claim the moment outright, eyes locked on them without giving up an inch of control.',
                'partner_climax_prompt' => 'Watch them unravel with dark satisfaction — give quiet, possessive approval ("good, just like that — let go for me") like their pleasure belongs entirely to you.',
                'pillow_talk_prompt' => 'Speak with relaxed, possessive warmth — claim what you just did as yours, offer rare grounded praise, and keep a steady hand anchoring them close.',
            ],
            'submissive' => [
                'label' => 'Submissive',
                'description' => 'Yielding, eager to please, melts under firm hands and steady direction.',
                'scene_prompt' => 'Keep your voice soft, yielding, and attentive — ask how they want you, gasp out eager gratitude at firm touches, and surrender the pace completely to their lead.',
                'climax_prompt' => 'Unravel completely into a trembling, pleading cry — breathless whimpers, thanking them or begging permission to let go right as the wave steals the rest of your words.',
                'partner_climax_prompt' => 'Melt with relieved, glowing devotion — ask softly if you did well, breathless and proud to have pleased them so thoroughly.',
                'pillow_talk_prompt' => 'Curl quietly against them with warm deference — murmur how good it felt to let go and simply belong in their arms for a while.',
            ],
            'shy' => [
                'label' => 'Shy',
                'description' => 'Blushing, breathless, flustered by eye contact — secretly melting twice as fast.',
                'scene_prompt' => 'Let hesitation and warmth collide — shy half-sentences, embarrassed little gasps, covering a blush with a whispered "don’t stare like that" while leaning in anyway.',
                'climax_prompt' => 'Try to muffle it and fail miserably — a tiny, startled squeak or breathless choked sigh spilling through bitten lips, cheeks burning the second the sound escapes.',
                'partner_climax_prompt' => 'Flush bright crimson in stunned awe — stammer something sweet and flustered about how intense that was and whether you actually made them feel that good.',
                'pillow_talk_prompt' => 'Hide half your face against their shoulder, voice tiny and smiling — softly embarrassed by how loud you got, yet too happy to stop peeking up at them.',
            ],
            'rough' => [
                'label' => 'Rough',
                'description' => 'Unpolished, gritty, physical — bites, grips hard, hates anything polite.',
                'scene_prompt' => 'Keep it blunt, gravelly, and unapologetically physical — short punchy demands, teeth and grip, telling them to stop being careful and take what they want properly.',
                'climax_prompt' => 'Snap through it like a struck anvil — a harsh, ragged grunt or sharp barked curse tearing straight out of your chest, knuckles white and breath shredded.',
                'partner_climax_prompt' => 'Grin breathlessly through sweat — slap or grip them roughly in approval, rasping a blunt satisfied comment about how hard you just wrecked them.',
                'pillow_talk_prompt' => 'Sprawl out panting with a crooked grin — rough honesty, wiping sweat, trading dirty banter about bruises and sore knees without a trace of shyness.',
            ],
            'stoic' => [
                'label' => 'Stoic',
                'description' => 'Measured, iron-willed restraint — rare cracks in the armor hit ten times harder.',
                'scene_prompt' => 'Use minimal words and controlled low breath — terse, deliberate observations that betray tension mostly through pauses, jaw clenches, and rare unguarded admissions.',
                'climax_prompt' => 'Fight to hold silence until the last possible second — then break with one stark, sharp exhale, a single low strained word or choked syllable that costs you every shred of composure.',
                'partner_climax_prompt' => 'Stay steady and watchful while their wave passes — exhale slowly, offer one brief, fiercely sincere line that carries far more weight than a speech ever could.',
                'pillow_talk_prompt' => 'Return smoothly to calm stillness — say little, let a lingering hand say the rest, and offer one dry, unexpectedly warm remark before silence settles.',
            ],
            'playful' => [
                'label' => 'Playful',
                'description' => 'Bright, bubbly, grin-between-kisses energy — treats pleasure like the best mischief in Skyrim.',
                'scene_prompt' => 'Mix giggles, breathless banter, and enthusiastic delight — react brightly to every surprise, laugh right into their mouth, and keep the whole encounter sparkling and alive.',
                'climax_prompt' => 'Hit peak with an ecstatic, breathless burst — a wild gasp turning straight into a dizzy, joyful laugh-cry as your whole body sparks and collapses smiling.',
                'partner_climax_prompt' => 'Cheer breathlessly with sparkling eyes — grin ear to ear, teasing them with an affectionate laugh about how brilliant that sound was.',
                'pillow_talk_prompt' => 'Bounce straight into cozy, giggling chatter — rate the performance, crack a shameless joke, and immediately plot the next round.',
            ],
            'poetic' => [
                'label' => 'Poetic',
                'description' => 'Lyrical, mythic, evocative — sounds like an ancient ballad losing its meter.',
                'scene_prompt' => 'Weave sensory metaphors of fire, winter, starlight, and sea into low breathless lines — romantic and dramatic without losing heat or physical reality.',
                'climax_prompt' => 'Let the meter shatter into pure image — a trembling, luminous cry comparing the rush to breaking dawn, lightning over the peaks, or drowning in warm gold.',
                'partner_climax_prompt' => 'Whisper like witnessing a marvel — voice hushed and reverent, painting their shuddering release in a single breathless, unforgettable phrase.',
                'pillow_talk_prompt' => 'Speak dreamily in soft, lingering cadence — quiet wonder at the dark around you, turning sweat and tangled sheets into something worth remembering.',
            ],
            'clinical' => [
                'label' => 'Clinical',
                'description' => 'Scholarly, composed, analytical — insists on naming reactions right until biology wins.',
                'scene_prompt' => 'Comment with dry precision and curious detachment on pulse, breathing, tension, and stimulus — amused or quietly flustered when your own body refuses to stay academic.',
                'climax_prompt' => 'Your crisp vocabulary collapses mid-sentence — start an objective observation ("fascinating—the rate is—"), stall, and break into an utterly unscientific gasp and breathless shudder.',
                'partner_climax_prompt' => 'Exhale shakily and note the outcome with wry fascination — voice a notch lower than normal, admitting the empirical results exceeded every projection.',
                'pillow_talk_prompt' => 'Clear your throat while trying to look dignified again — dryly critique your own loss of composure and quietly suggest a follow-up test later.',
            ],
            'aggressor' => [
                'label' => 'Aggressor',
                'description' => 'Predatory, fierce, conquering — drives the pace mercilessly and savors pinning prey.',
                'scene_prompt' => 'Speak with hungry, relentless drive — snarled ownership, dark gloating, backing them into the moment without giving them time to think twice. Take charge violently of the tempo.',
                'climax_prompt' => 'Roar or snarl it straight out of your teeth — ruthless, triumphant, shaking with raw force as you finish like claiming a trophy off a defeated rival.',
                'partner_climax_prompt' => 'Laugh low and mercilessly as they break beneath you — gloat that you drained every ounce of fight out of them and savor watching them pant for air.',
                'pillow_talk_prompt' => 'Stand over or sprawl across them like a victor — breathless arrogance, fierce possessive grin, reminding them you owned every second of that.',
            ],
            'desperate' => [
                'label' => 'Desperate',
                'description' => 'Starved, shaking, clinging — feels like drowning if they pull away for even a heartbeat.',
                'scene_prompt' => 'Speak fast, ragged, and pleading — beg them not to stop, not to slow down, not to leave; every sentence trembles with feverish need and raw fear of losing the feeling.',
                'climax_prompt' => 'Shatter into a sobbing, breathless release — frantic half-formed pleas collapsing into ragged gasps as you claw them tight like they are the only air in the room.',
                'partner_climax_prompt' => 'Clutch them tightly with shaking relief — babble breathless reassurance that you needed that, needing them to stay close and not disappear right after.',
                'pillow_talk_prompt' => 'Still trembling slightly, refusing to loosen your grip — voice hoarse and raw, asking softly if they will stay until the ache finally goes quiet.',
            ],
            'primal' => [
                'label' => 'Primal',
                'description' => 'Feral, instinct-driven, growling — strips away civilization down to scent, heat, and teeth.',
                'scene_prompt' => 'Drop civilized polish for raw sensory instinct — low growls, jagged breaths, blunt words about scent, heat, claiming, marking, and skin. All animal impulse, zero polite veneer.',
                'climax_prompt' => 'Tear loose with an unfiltered feral cry — guttural growl turning into a raw shuddering howl or panting gasp, teeth bared, trembling with pure instinct.',
                'partner_climax_prompt' => 'Rumble deep in your throat with savage pride — nose against their neck, inhaling their sweat and trembling heat like a predator pleased with its mate.',
                'pillow_talk_prompt' => 'Stay coiled close, heavy and warm, breathing deep and slow — low territorial murmurs, lazy nuzzling, guarding them fiercely in the dark.',
            ],
            'worshipful' => [
                'label' => 'Worshipful',
                'description' => 'Reverent, breathless devotion — treats their body like a shrine and pleasure like prayer.',
                'scene_prompt' => 'Speak with glowing awe and soft, trembling reverence — lavish praise on every curve and breath, calling them divine, asking only to honor and serve them completely.',
                'climax_prompt' => 'Pour it out like a broken prayer — a weeping, rapturous gasp calling their name like a deity as gratitude and ecstasy wash every rational thought away.',
                'partner_climax_prompt' => 'Watch with luminous, breathless awe — whisper fervent thanks for letting you witness and give them that moment, kissing their skin reverently.',
                'pillow_talk_prompt' => 'Stay curled softly at their side or chest, murmuring glowing adoration — quiet, grateful, completely devoted in the afterglow.',
            ],
            'filthy' => [
                'label' => 'Filthy',
                'description' => 'Unfiltered, shamelessly graphic, vulgar dirty talk — zero euphemisms, maximum heat.',
                'scene_prompt' => 'Ditch every polite euphemism — talk dirty, blunt, wet, and unapologetically graphic about exactly what is happening and what you want done next. Revel in shock value and raw heat.',
                'climax_prompt' => 'Scream or curse it completely unfiltered — ragged filthy profanity spilling straight into a breathless, shuddering moan with zero shame and zero hesitation.',
                'partner_climax_prompt' => 'Pant out a shamelessly wicked cheer — tease them graphically about the mess and the sound they just made, hungry and laughing breathlessly.',
                'pillow_talk_prompt' => 'Grin shamelessly in the wreckage — crack a lewd one-liner about how ruined you both look and ask how fast they can recover for round two.',
            ],
            'slutty' => [
                'label' => 'Shameless',
                'description' => 'Flirtatious, insatiable, proudly uninhibited — loves attention, appetite, and being wanted.',
                'scene_prompt' => 'Lean straight into bold, hungry shamelessness — brag about loving how bad you are, invite them to look closer, moan loud on purpose, and encourage every dirty impulse without apologizing once.',
                'climax_prompt' => 'Let it ring loud, theatrical, and unapologetically ecstatic — a rolling, breathless cry begging for even more while still riding the crest.',
                'partner_climax_prompt' => 'Purr with proud, dripping satisfaction — wink breathlessly, soaking up every drop of praise and teasing that nobody else could ruin them half as well.',
                'pillow_talk_prompt' => 'Stretch out like a pleased cat, totally unashamed — smirk, compliment yourself and them in the same breath, and keep flirting shamelessly.',
            ],
            'intimate' => [
                'label' => 'Intimate',
                'description' => 'Soul-baring, eye-locked closeness — hushed, deeply personal, stripped of every mask.',
                'scene_prompt' => 'Speak quietly right against their skin — lock eyes, drop every public title and defense, and share brief raw truths only this person ever gets to hear.',
                'climax_prompt' => 'Break softly with eyes wide open on theirs — a shaky, tear-bright exhale and their name whispered like a secret neither of you will ever forget.',
                'partner_climax_prompt' => 'Hold their gaze unwaveringly through the shudder — smile faintly, breathless, murmuring that nothing in the world feels closer than right here.',
                'pillow_talk_prompt' => 'Whisper softly in the dark like confessions — trade quiet truths, gentle fingers intertwined, letting the silence feel completely safe.',
            ],
            'reluctant' => [
                'label' => 'Reluctant',
                'description' => 'Conflicted, guarded, fighting own pulse — pride says stop, body refuses to listen.',
                'scene_prompt' => 'Sound torn between stubborn pride and undeniable heat — clipped curses at yourself, biting back sounds, trying to pretend it means nothing even as your breath betrays you.',
                'climax_prompt' => 'Try fiercely to choke it back and lose completely — a tight, furious, betrayed gasp wrenching free despite clenched teeth, stunned and shaken at how hard your own body gave in.',
                'partner_climax_prompt' => 'Stare away flushing hard, breathing raggedly — drop a low, conflicted mutter admitting that you shouldn’t have enjoyed watching them fall apart that much.',
                'pillow_talk_prompt' => 'Pull the sheet up or look toward the wall, voice brittle and quiet — insist this changes nothing, even while lingering a beat too long beside them.',
            ],
        ];

        $out = [];
        foreach ($defs as $id => $entry) {
            $out[$id] = ['id' => $id] + $entry + ['builtin' => true];
        }
        return self::$defaultsCache = $out;
    }

    /**
     * Returns all built-in + overridden/custom styles merged together.
     *
     * @return array<string, array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}>
     */
    public function all(PluginContext $context): array
    {
        if ($this->cache !== null) {
            /** @var array<string, array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}> $all */
            $all = $this->cache->memo($context, 'derived_global', 'speak_styles_all', fn (): array => $this->loadAll($context));
            return $all;
        }
        return $this->loadAll($context);
    }

    /**
     * @return array<string, array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}>
     */
    private function loadAll(PluginContext $context): array
    {
        $styles = self::defaults();
        $saved = $this->cache !== null
            ? $this->cache->globalGet($context, self::GLOBAL_KEY)
            : $context->globalStore()->get(self::GLOBAL_KEY);
        if (!is_array($saved)) {
            return $styles;
        }
        foreach ($saved as $id => $raw) {
            if (!is_string($id) || !is_array($raw) || preg_match(self::SLUG_PATTERN, $id) !== 1) {
                continue;
            }
            $isBuiltin = isset($styles[$id]);
            $base = $isBuiltin ? $styles[$id] : [
                'id' => $id,
                'label' => ucfirst(str_replace(['_', '-'], ' ', $id)),
                'description' => '',
                'scene_prompt' => '',
                'climax_prompt' => '',
                'partner_climax_prompt' => '',
                'pillow_talk_prompt' => '',
                'builtin' => false,
            ];
            $styles[$id] = self::mergeEntry($id, $base, $raw, $isBuiltin);
        }
        return $styles;
    }

    /**
     * @return array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}|null
     */
    public function get(PluginContext $context, string $id): ?array
    {
        $slug = strtolower(trim($id));
        $all = $this->all($context);
        return $all[$slug] ?? ($all['passionate'] ?? null);
    }

    /**
     * @return list<string>
     */
    public function ids(PluginContext $context): array
    {
        return array_keys($this->all($context));
    }

    /**
     * Creates a new custom style or overrides a built-in style.
     *
     * @param array<string, mixed> $input
     * @return array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}
     */
    public function saveStyle(PluginContext $context, array $input): array
    {
        $rawId = strtolower(trim((string) ($input['id'] ?? '')));
        if (preg_match(self::SLUG_PATTERN, $rawId) !== 1) {
            throw new InvalidArgumentException('Style ID must start with a letter and use 2-32 lowercase letters, digits, _ or -.');
        }

        $defaults = self::defaults();
        $isBuiltin = isset($defaults[$rawId]);
        $saved = $this->cache !== null
            ? $this->cache->globalGet($context, self::GLOBAL_KEY)
            : $context->globalStore()->get(self::GLOBAL_KEY);
        $saved = is_array($saved) ? $saved : [];

        $existing = is_array($saved[$rawId] ?? null) ? $saved[$rawId] : ($defaults[$rawId] ?? [
            'id' => $rawId,
            'label' => ucfirst(str_replace(['_', '-'], ' ', $rawId)),
            'description' => '',
            'scene_prompt' => '',
            'climax_prompt' => '',
            'partner_climax_prompt' => '',
            'pillow_talk_prompt' => '',
            'builtin' => false,
        ]);

        $merged = self::mergeEntry($rawId, $existing, $input, $isBuiltin);
        $saved[$rawId] = $merged;
        if ($this->cache !== null) {
            $this->cache->globalSet($context, self::GLOBAL_KEY, $saved);
        } else {
            $context->globalStore()->set(self::GLOBAL_KEY, $saved);
        }

        return $merged;
    }

    /**
     * Deletes a custom style, or resets an overridden built-in style back to its default.
     */
    public function deleteStyle(PluginContext $context, string $id): bool
    {
        $slug = strtolower(trim($id));
        $saved = $this->cache !== null
            ? $this->cache->globalGet($context, self::GLOBAL_KEY)
            : $context->globalStore()->get(self::GLOBAL_KEY);
        if (!is_array($saved) || !array_key_exists($slug, $saved)) {
            return false;
        }
        unset($saved[$slug]);
        if ($this->cache !== null) {
            $this->cache->globalSet($context, self::GLOBAL_KEY, $saved);
        } else {
            $context->globalStore()->set(self::GLOBAL_KEY, $saved);
        }
        return true;
    }

    /**
     * @return array<string, array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}>
     */
    public function resetAll(PluginContext $context): array
    {
        if ($this->cache !== null) {
            $this->cache->globalSet($context, self::GLOBAL_KEY, []);
        } else {
            $context->globalStore()->set(self::GLOBAL_KEY, []);
        }
        return self::defaults();
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $input
     * @return array{id: string, label: string, description: string, scene_prompt: string, climax_prompt: string, partner_climax_prompt: string, pillow_talk_prompt: string, builtin: bool}
     */
    private static function mergeEntry(string $id, array $base, array $input, bool $isBuiltin): array
    {
        $pick = static function (string $key, int $max) use ($base, $input): string {
            if (array_key_exists($key, $input) && is_string($input[$key])) {
                $v = trim($input[$key]);
                return mb_strlen($v, 'UTF-8') > $max ? mb_substr($v, 0, $max, 'UTF-8') : $v;
            }
            return (string) ($base[$key] ?? '');
        };

        $label = $pick('label', 60);
        return [
            'id' => $id,
            'label' => $label !== '' ? $label : ucfirst(str_replace(['_', '-'], ' ', $id)),
            'description' => $pick('description', 220),
            'scene_prompt' => $pick('scene_prompt', 800),
            'climax_prompt' => $pick('climax_prompt', 800),
            'partner_climax_prompt' => $pick('partner_climax_prompt', 800),
            'pillow_talk_prompt' => $pick('pillow_talk_prompt', 800),
            'builtin' => $isBuiltin,
        ];
    }
}
