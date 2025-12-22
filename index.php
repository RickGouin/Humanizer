<?php
/**
 * Project Name: AI Humanizer
 * Description: Make AI generated text seem more human-like.
 * License: GPLv3
 * Version: 1.0
 * Author: Rick Gouin
 * Website: http://www.rickgouin.com
 */

if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

function normalize_aggressiveness_level(int $aggr): float
{
    $mapping = [1 => 0.0, 2 => 0.5, 3 => 1.0];

    if (isset($mapping[$aggr])) {
        return $mapping[$aggr];
    }

    $normalized = ($aggr - 1) / 2;

    return max(0.0, min(1.0, $normalized));
}

function apply_contextual_contractions(string $text, array $contractions): string
{
    foreach ($contractions as $plain => $contracted) {
        $token = '__AIH_NO_CONTRACT_' . strtoupper(str_replace(' ', '_', $plain)) . '__';
        $escaped = preg_quote($plain, '/');

        $text = preg_replace(
            '/(^|[\.!?]\s+|\n\s+)(\b' . $escaped . '\b)/im',
            '$1' . $token,
            $text
        ) ?? $text;

        $text = preg_replace('/\b' . $escaped . '\b/i', $contracted, $text) ?? $text;

        $text = str_replace($token, $plain, $text);
    }

    return $text;
}

function soften_dashes(string $text, int $aggr): string
{
    $protect = function (string $segment, array &$protected, string $pattern): string {
        return preg_replace_callback(
            $pattern,
            function ($m) use (&$protected) {
                $token = '__AIH_PROTECTED_DASH_' . count($protected) . '__';
                $protected[$token] = $m[0];

                return $token;
            },
            $segment
        ) ?? $segment;
    };

    $dashLimit = [1 => 0, 2 => 1, 3 => 1];
    $fillerList = [
        'well',
        'honestly',
        'to be honest',
        'frankly',
        'actually',
        'in fact',
        'kind of',
        'sort of',
    ];
    $fillerPattern = '/\s*(?:[,;:]\s*)?(?:[—–]|--|-(?=\s))(?:\s*)((?:' . implode('|', array_map('preg_quote', $fillerList)) . ')(?:,)?)(\s*)/iu';

    $applyDashSoftening = function (string $segment) use ($aggr, $protect, $dashLimit, $fillerPattern, $fillerList): string {
        $protected = [];
        $patterns  = [
            '/`[^`]+`/u',
            '/https?:\/\/[^\s]+/iu',
            '/\bwww\.[^\s]+/iu',
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu',
            '/\b\d{4}-\d{2}-\d{2}\b/u',
            '/\bv?\d+(?:\.\d+){1,}(?:-[A-Za-z0-9]+)?\b/u',
            '/\b[A-Z]{2,}[-_]\d+\b/u',
            '/^\s*-\s+\S.*$/mu',
        ];

        foreach ($patterns as $pattern) {
            $segment = $protect($segment, $protected, $pattern);
        }

        // Normalize dash glyphs to simplify later matching.
        $segment = str_replace(['–'], '—', $segment);

        // Add breathing room around tight punctuation dashes so spaced patterns can apply.
        $fillerStarts = implode('|', array_map('preg_quote', $fillerList));
        $segment = preg_replace('/(?<=\pL|\pN)—{1,2}(?=\pL|\pN)/u', ' — ', $segment) ?? $segment;
        $segment = preg_replace('/(?<=\pL|\pN)--(?=\pL|\pN)/u', ' -- ', $segment) ?? $segment;
        $segment = preg_replace('/(?<=\pL|\pN)—(?=(?:' . $fillerStarts . ')\b)/iu', ' — ', $segment) ?? $segment;

        // Turn paired dash asides into parentheses when they read like parenthetical inserts.
        $segment = preg_replace_callback(
            '/([^\n\.!?]{2,200}?)(?:\s*(?:[—–-]{1,2}|--)\s*)([^\n]{1,80}?)(?:\s*(?:[—–-]{1,2}|--)\s*)([^\n]{2,220}?)(?=(?:[\.!?](?:\s|$)|\n|$))/u',
            function ($m) {
                $left   = rtrim($m[1]);
                $middle = trim($m[2]);
                $right  = ltrim($m[3]);

                if (mb_strlen($middle) > 80 || $middle === '') {
                    return $m[0];
                }

                return rtrim($left) . ' (' . $middle . ') ' . ltrim($right);
            },
            $segment
        );

        // Remove dash breaks before filler phrases or convert them to commas.
        $segment = preg_replace_callback(
            $fillerPattern,
            function ($m) {
                $filler = trim($m[1], " \t,");
                $drop   = ['well', 'actually', 'frankly'];

                if (in_array(mb_strtolower($filler), $drop, true)) {
                    return ', ' . ($m[2] === '' ? '' : $m[2]);
                }

                $tailComma = str_contains($m[1], ',');
                $replacement = ', ' . $filler;
                if ($tailComma) {
                    $replacement .= ', ';
                } else {
                    $replacement .= ' ';
                }

                return $replacement;
            },
            $segment
        );

        // Apply dash density handling per paragraph.
        $limit = $dashLimit[$aggr] ?? 1;
        $dashCount = 0;
        $segment = preg_replace_callback(
            '/(\b[^\n\.!?]{6,240}?)(\s*(?:[—–]|--|-(?=\s))\s*)([^\n]{4,240}?)(?=(?:[\.!?](?:\s|$)|\n|$))/u',
            function ($m) use ($aggr, $limit, &$dashCount) {
                $dashCount++;
                $left  = rtrim($m[1]);
                $right = ltrim($m[3]);

                if (trim($m[2]) === '-' && preg_match('/\pL$/u', $left) && preg_match('/^\pL/u', $right)) {
                    return $m[0];
                }

                if (preg_match('/^(but|however|though|yet)\b/i', $right)) {
                    return $left . ', ' . $right;
                }

                $leftLen  = mb_strlen($left);
                $rightLen = mb_strlen($right);

                $forceStop = ($dashCount > $limit) || $aggr >= 3 || $rightLen > 90 || $leftLen > 120;
                if ($forceStop) {
                    return rtrim($left, ',;') . '. ' . ucfirst($right);
                }

                return $left . ', ' . $right;
            },
            $segment
        );

        // Any leftover spaced dash punctuation gets softened to a comma.
        $segment = preg_replace('/\s+[—–]\s+/u', ', ', $segment) ?? $segment;
        $segment = preg_replace('/\s+--\s+/u', ', ', $segment) ?? $segment;
        $segment = preg_replace('/\s+-\s+/u', ', ', $segment) ?? $segment;

        // Clean up remaining punctuation dashes that slipped through without spaces.
        $segment = preg_replace('/(?<!\pL|\pN)—(?=\s|[\.,;:!?]|$)/u', ', ', $segment) ?? $segment;
        $segment = preg_replace('/(?<=\s|[\.,;:!?]|^)—(?!\pL|\pN)/u', ', ', $segment) ?? $segment;
        $segment = preg_replace('/(?<!\pL|\pN)--(?=\s|[\.,;:!?]|$)/u', ', ', $segment) ?? $segment;

        // Clean up doubled commas and stray spaces that can occur after replacements.
        $segment = preg_replace('/,\s*,/u', ', ', $segment) ?? $segment;
        $segment = preg_replace('/\s{2,}/u', ' ', $segment) ?? $segment;

        return strtr($segment, $protected);
    };

    $parts = preg_split('/(\n\n+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

    foreach ($parts as $idx => $part) {
        if ($part === '' || preg_match('/^\n+$/', $part)) {
            continue;
        }

        $parts[$idx] = $applyDashSoftening($part);
    }

    return implode('', $parts);
}

function adjust_phrase_case(string $source, string $replacement): string
{
    if ($source === '') {
        return $replacement;
    }

    if (mb_strtoupper($source, 'UTF-8') === $source) {
        return mb_strtoupper($replacement, 'UTF-8');
    }

    if (mb_convert_case($source, MB_CASE_TITLE, 'UTF-8') === $source) {
        return mb_convert_case($replacement, MB_CASE_TITLE, 'UTF-8');
    }

    return $replacement;
}

function apply_lexical_replacements(string $text, array $replacements, float $aggrLevel): string
{
    if ($replacements === []) {
        return $text;
    }

    usort($replacements, function ($a, $b) {
        return mb_strlen($b['from']) <=> mb_strlen($a['from']);
    });

    foreach ($replacements as $item) {
        $from = $item['from'] ?? '';
        $to   = $item['to'] ?? '';
        $min  = $item['min_aggressiveness'] ?? 0;
        $max  = $item['max_aggressiveness'] ?? 1;

        if ($from === '' || $to === '') {
            continue;
        }

        if ($aggrLevel < $min || $aggrLevel > $max) {
            continue;
        }

        $escaped = preg_quote($from, '/');
        $pattern = '/(?<![\p{L}\p{N}])(?P<match>' . $escaped . ')(?![\p{L}\p{N}])/iu';

        $text = preg_replace_callback(
            $pattern,
            function ($m) use ($to) {
                $match = $m['match'];
                $replacement = adjust_phrase_case($match, $to);

                return $replacement;
            },
            $text
        ) ?? $text;
    }

    return $text;
}

function inject_sentence_prefixes(string $text, array $config, bool $allowed): string
{
    if (!$allowed) {
        return $text;
    }

    $phrases     = $config['phrases'];
    $pattern     = $config['pattern'];
    $max         = $config['max'];
    $minGap      = $config['min_gap'];
    $offsetKey   = $config['offset_key'];
    $chance      = $config['chance'];
    $avoidStarts = $config['avoid_starts'] ?? [];

    $inserted  = 0;
    $lastPos   = -999999;

    return preg_replace_callback(
        $pattern,
        function ($m) use (&$inserted, &$lastPos, $max, $minGap, $phrases, $offsetKey, $chance, $avoidStarts) {
            if ($inserted >= $max) {
                return $m[1] . $m[2];
            }

            $pos = 0;
            if (isset($GLOBALS[$offsetKey])) {
                $pos = (int)$GLOBALS[$offsetKey];
            }
            $GLOBALS[$offsetKey] = $pos + mb_strlen($m[0]);

            if (($pos - $lastPos) < $minGap) {
                return $m[1] . $m[2];
            }

            $sentence = $m[2];
            foreach ($phrases as $pref) {
                if (preg_match('/^\s*' . preg_quote($pref, '/') . '/iu', $sentence)) {
                    return $m[1] . $m[2];
                }
            }
            if ($avoidStarts && preg_match($avoidStarts, $sentence)) {
                return $m[1] . $m[2];
            }

            if (mt_rand(1, 100) <= $chance) {
                $chosen = $phrases[array_rand($phrases)];
                $inserted++;
                $lastPos = $pos;
                return $m[1] . $chosen . $m[2];
            }

            return $m[1] . $m[2];
        },
        $text
    );
}

function insert_engineer_clauses(string $text, array $config, bool $allowed): string
{
    if (!$allowed) {
        return $text;
    }

    $phrases   = $config['phrases'];
    $pattern   = $config['pattern'];
    $max       = $config['max'];
    $minGap    = $config['min_gap'];
    $offsetKey = $config['offset_key'];
    $chance    = $config['chance'];
    $skipIf    = $config['skip_if'];

    $inserted = 0;
    $lastPos  = -999999;

    return preg_replace_callback(
        $pattern,
        function ($m) use (&$inserted, &$lastPos, $max, $minGap, $phrases, $offsetKey, $chance, $skipIf) {
            if ($inserted >= $max) {
                return $m[1] . $m[2];
            }

            $pos = 0;
            if (isset($GLOBALS[$offsetKey])) {
                $pos = (int)$GLOBALS[$offsetKey];
            }
            $GLOBALS[$offsetKey] = $pos + mb_strlen($m[0]);

            if (($pos - $lastPos) < $minGap) {
                return $m[1] . $m[2];
            }

            $sentence = $m[2];
            if (preg_match($skipIf, $sentence)) {
                return $m[1] . $m[2];
            }

            if (mt_rand(1, 100) <= $chance) {
                $ins = $phrases[array_rand($phrases)];
                $replaced = preg_replace('/, /', ',' . $ins, $sentence, 1);
                $inserted++;
                $lastPos = $pos;
                return $m[1] . ($replaced ?? $sentence);
            }

            return $m[1] . $m[2];
        },
        $text
    );
}

function append_hedges(string $text, array $config, bool $allowed): string
{
    if (!$allowed) {
        return $text;
    }

    $hedges    = $config['phrases'];
    $pattern   = $config['pattern'];
    $max       = $config['max'];
    $minGap    = $config['min_gap'];
    $offsetKey = $config['offset_key'];
    $chance    = $config['chance'];
    $minLength = $config['min_length'];
    $avoid     = $config['avoid'];

    $inserted = 0;
    $lastPos  = -999999;

    return preg_replace_callback(
        $pattern,
        function ($m) use (&$inserted, &$lastPos, $max, $minGap, $hedges, $offsetKey, $chance, $minLength, $avoid) {
            if ($inserted >= $max) {
                return $m[1] . $m[2];
            }

            $pos = 0;
            if (isset($GLOBALS[$offsetKey])) {
                $pos = (int)$GLOBALS[$offsetKey];
            }
            $GLOBALS[$offsetKey] = $pos + mb_strlen($m[0]);

            if (($pos - $lastPos) < $minGap) {
                return $m[1] . $m[2];
            }

            $sentence = $m[2];
            if (!preg_match('/\.\s*$/u', $sentence)) {
                return $m[1] . $m[2];
            }
            if (mb_strlen(trim($sentence)) < $minLength) {
                return $m[1] . $m[2];
            }
            if (preg_match($avoid, $sentence)) {
                return $m[1] . $m[2];
            }

            if (mt_rand(1, 100) <= $chance) {
                $chosen = $hedges[array_rand($hedges)];
                $out = preg_replace('/\.$/u', $chosen . '.', $sentence);
                $inserted++;
                $lastPos = $pos;
                return $m[1] . ($out ?? $sentence);
            }

            return $m[1] . $m[2];
        },
        $text
    );
}

function add_sales_lines(string $text, array $config, bool $allowed): string
{
    if (!$allowed) {
        return $text;
    }

    $lines = $config['phrases'];
    $pattern = $config['pattern'];
    $chance = $config['chance'];
    $max = $config['max'];
    $avoid = $config['avoid'];

    $alreadyHas = preg_match($avoid, $text);
    if ($alreadyHas) {
        return $text;
    }

    $count = 0;

    return preg_replace_callback(
        $pattern,
        function ($m) use (&$count, $lines, $chance, $max) {
            if ($count >= $max) {
                return $m[1] . $m[2];
            }
            if (mt_rand(1, 100) <= $chance) {
                $count++;
                return $m[1] . $lines[array_rand($lines)] . $m[2];
            }
            return $m[1] . $m[2];
        },
        $text
    );
}

function get_persona_configs(): array
{
    static $configs;

    if ($configs === null) {
        $configs = require __DIR__ . '/personas.php';
    }

    return $configs;
}

function process_persona_rule(string $text, array $rule, bool $allowPrefixes): string
{
    switch ($rule['type']) {
        case 'contractions':
            return apply_contextual_contractions($text, $rule['data']);
        case 'patterns':
            foreach ($rule['data'] as $pattern => $replacement) {
                $text = preg_replace($pattern, $replacement, $text) ?? $text;
            }

            return $text;
        case 'sentence_prefix':
            return inject_sentence_prefixes($text, $rule['data'], $allowPrefixes);
        case 'engineer_clause':
            return insert_engineer_clauses($text, $rule['data'], $allowPrefixes);
        case 'hedges':
            return append_hedges($text, $rule['data'], $allowPrefixes);
        case 'sales_lines':
            return add_sales_lines($text, $rule['data'], $allowPrefixes);
        case 'cleanup_spacing':
            $text = preg_replace('/[ \t]{2,}/u', ' ', $text) ?? $text;
            $text = preg_replace('/\s+([\,\.\!\?\;\:])/u', '$1', $text) ?? $text;

            return $text;
        default:
            return $text;
    }
}

function apply_persona(string $text, string $persona, float $aggrLevel): string
{
    $allowPrefixes = mb_strlen($text) >= 120;
    $configs = get_persona_configs();
    $config = $configs[$persona] ?? $configs['neutral'];

    foreach ($config['rules'] as $rule) {
        $text = process_persona_rule($text, $rule, $allowPrefixes);
    }

    if (!empty($config['lexical_replacements'])) {
        $text = apply_lexical_replacements($text, $config['lexical_replacements'], $aggrLevel);
    }

    return $text;
}

function humanize_text(string $text, int $aggr, string $persona): string
{
    $aggrLevel = normalize_aggressiveness_level($aggr);
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace("/[ \t]+/", " ", $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);

    $text = soften_dashes($text, $aggr);

    $text = apply_persona($text, $persona, $aggrLevel);

    return trim($text);
}

$inputText  = $_POST['input_text'] ?? '';
$aggr       = $_POST['aggressiveness'] ?? 2;
$persona    = $_POST['persona'] ?? 'neutral';
$personaConfigs = get_persona_configs();

$validPersonas = array_keys($personaConfigs);
if (!in_array($persona, $validPersonas, true)) {
    $persona = 'neutral';
}

$outputText = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && trim($inputText) !== '') {
    $outputText = humanize_text($inputText, $aggr, $persona);
}

$hasOutput = trim($outputText) !== '';

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>AI Style Humanizer</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="style.css">
</head>

<body>
<div class="shell">
<header>
    <h1>AI Style Humanizer</h1>
    <span class="sub">Make LLM text feel more like a person wrote it.</span>
</header>

<div class="card">
<form method="post">
<div class="grid">

<div>
    <div class="field-header">
        <label for="input-text">Input Text</label>
        <button type="button" class="btn-copy" data-target="input-text" aria-label="Copy input text" title="Copy">📋</button>
    </div>
    <textarea id="input-text" name="input_text"><?php echo htmlspecialchars($inputText); ?></textarea>

    <div class="controls-row">
        <div class="slider-wrap control-block">
            <span class="slider-label">How aggressively should text be modified?</span>
            <div class="slider-track">
                <span>subtle</span>
                <input type="range" name="aggressiveness" min="1" max="3" value="<?php echo $aggr; ?>">
                <span>significant</span>
            </div>
        </div>

        <div class="persona-wrap control-block">
            <span>Persona</span>
            <select name="persona">
                <?php foreach ($personaConfigs as $personaKey => $personaConfig): ?>
                    <?php
                        $label = $personaConfig['label'] ?? $personaConfig['title'] ?? ucfirst($personaKey);
                        $selected = $persona === $personaKey ? 'selected' : '';
                    ?>
                    <option value="<?php echo htmlspecialchars($personaKey); ?>" <?php echo $selected; ?>><?php echo htmlspecialchars($label); ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="action-wrap control-block">
            <button class="btn-primary btn-submit">Humanize</button>
        </div>
    </div>
</div>

<?php if ($hasOutput): ?>
<div class="output-wrapper">
    <div class="field-header">
        <label for="output-text">Humanized Output</label>
        <button type="button" class="btn-copy" data-target="output-text" aria-label="Copy output text" title="Copy">📋</button>
    </div>
    <textarea id="output-text" readonly><?php echo htmlspecialchars($outputText); ?></textarea>

</div>

<div class="persona-details">
    <div class="info-card">
        <h3 class="card-title">Personas Legend</h3>
        <div class="persona-legend">
            <?php foreach ($personaConfigs as $personaConfig): ?>
                <?php if (empty($personaConfig['title']) || empty($personaConfig['description'])) { continue; } ?>
                <strong><?php echo htmlspecialchars($personaConfig['title']); ?></strong>: <?php echo htmlspecialchars($personaConfig['description']); ?><br>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="info-card">
        <h3 class="card-title">What We Scan For</h3>
        <ul class="rule-legend">
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Detects excessive em dashes and hyphen breaks common in AI-generated text and converts them into commas, periods, or parentheses when appropriate, while preserving valid hyphenated terms, dates, versions, and identifiers.">?</span>
                <span class="rule-label">Dash Overuse &amp; Dash Style</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Identifies dash-based interruptions within sentences and restructures them into smoother, more natural sentence flows that read like human-written prose.">?</span>
                <span class="rule-label">Unnatural Sentence Breaks</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Removes or replaces words identified by this study as being common indicators of AI generated text.">?</span>
                <span class="rule-label">Remove Certain Words</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Converts formal phrase pairs (such as “do not” or “it is”) into natural contractions (“don’t,” “it’s”) in casual contexts, while avoiding sentence starts and protected content.">?</span>
                <span class="rule-label">Contraction Opportunities</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Replaces stiff, vague, or AI-heavy wording with clearer, more natural alternatives based on the selected writing persona.">?</span>
                <span class="rule-label">Overly Formal or Generic Phrasing</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Detects repetitive or robotic sentence beginnings and occasionally inserts natural human-style lead-ins, with strict limits to prevent overuse.">?</span>
                <span class="rule-label">Repetitive Sentence Openers</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="In academic or formal writing, selectively adds cautious qualifiers such as “to some extent” or “in many cases” to better reflect human reasoning and uncertainty.">?</span>
                <span class="rule-label">Missing Human Qualifiers (Hedges)</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="In technical personas, inserts real-world framing phrases like “In practice” or “Under the hood” to signal hands-on experience rather than abstract explanation.">?</span>
                <span class="rule-label">Technical Context Signals</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Removes or softens vague intensifiers such as “really,” “very,” and “quite” when they reduce clarity, precision, or professionalism.">?</span>
                <span class="rule-label">Overuse of Intensifiers</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="In marketing mode, detects benefit-light language and may add a single outcome-focused sentence to emphasize value, while avoiding repetitive or overly promotional phrasing.">?</span>
                <span class="rule-label">Sales &amp; Marketing Flatness</span>
            </li>
            <li>
                <span class="rule-icon" tabindex="0" data-tooltip="Cleans up extra spaces, awkward punctuation spacing, and duplicated commas that commonly appear after automated text generation or editing.">?</span>
                <span class="rule-label">Spacing &amp; Punctuation Noise</span>
            </li>
        </ul>
    </div>
</div>
<?php endif; ?>

</div>
</form>
</div>

<footer class="page-footnote">
    <em>Humanizer by <a href="https://www.rickgouin.com" target="_blank" rel="noopener">Rick Gouin</a></em>
</footer>
</div>
<script>
document.querySelectorAll('.btn-copy').forEach((btn) => {
  btn.addEventListener('click', () => {
    const targetId = btn.dataset.target;
    const field = document.getElementById(targetId);
    if (!field) {
      return;
    }

    const originalText = btn.textContent;
    const updateState = (text) => {
      btn.textContent = text;
      btn.classList.add('copied');
      setTimeout(() => {
        btn.textContent = originalText;
        btn.classList.remove('copied');
      }, 1500);
    };

    const copyWithSelection = () => {
      field.select();
      field.setSelectionRange(0, field.value.length);
      const success = document.execCommand('copy');
      field.setSelectionRange(0, 0);
      return success;
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(field.value).then(() => {
        updateState('Copied!');
      }).catch(() => {
        if (copyWithSelection()) {
          updateState('Copied!');
        }
      });
    } else if (copyWithSelection()) {
      updateState('Copied!');
    }
  });
});
</script>
</body>
</html>
