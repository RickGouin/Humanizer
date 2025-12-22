<?php
/**
 * Project Name: AI Humanizer
 * Description: This file contains the personas and other configurable items
 * License: GPLv3
 * Version: 1.0
 * Author: Rick Gouin
 * Website: http://www.rickgouin.com
 */
$contractions = [
    'do not'   => "don't",
    'does not' => "doesn't",
    'did not'  => "didn't",
    'it is'    => "it's",
    'can not'  => "can't",
    'cannot'   => "can't",
    'will not' => "won't",
    'we are'   => "we're",
    'they are' => "they're",
    'you are'  => "you're",
    'is not'   => "isn't",
    'are not'  => "aren't",
];

$lexicalReplacements = [
    ['from' => 'delve', 'to' => 'explore'],
    ['from' => 'delves', 'to' => 'explores'],
    ['from' => 'delving', 'to' => 'exploring'],
    ['from' => 'underscores', 'to' => 'shows'],
    ['from' => 'showcasing', 'to' => 'showing'],
    ['from' => 'demonstrate', 'to' => 'show'],
    ['from' => 'utilizes', 'to' => 'uses'],
    ['from' => 'utilize', 'to' => 'use'],
    ['from' => 'illustrates', 'to' => 'shows'],
    ['from' => 'exhibits', 'to' => 'shows'],
    ['from' => 'in order to', 'to' => 'to'],
    ['from' => 'whereas', 'to' => 'while'],
    ['from' => 'notwithstanding', 'to' => 'but'],
    ['from' => 'therefore', 'to' => 'so'],
    ['from' => 'hence', 'to' => 'so'],
    ['from' => 'moreover', 'to' => 'also'],
    ['from' => 'subsequently', 'to' => 'then'],
    ['from' => 'facilitate', 'to' => 'help'],
    ['from' => 'pertinent', 'to' => 'relevant'],
    ['from' => 'prior to', 'to' => 'before'],
    ['from' => 'substantially', 'to' => 'significantly'],
    ['from' => 'analyze', 'to' => 'study'],
    ['from' => 'via', 'to' => 'through'],
    ['from' => 'despite the fact that', 'to' => 'although'],
    ['from' => 'attributed to', 'to' => 'caused by'],
    ['from' => 'because of', 'to' => 'due to'],
];

return [
    'neutral' => [
        'title' => 'Neutral',
        'label' => 'Neutral (baseline)',
        'description' => 'Minimal smoothing; keeps structure intact',
        'lexical_replacements' => $lexicalReplacements,
        'rules' => [],
    ],
    'casual' => [
        'title' => 'Casual (email, chat, LinkedIn)',
        'description' => 'Adds contractions and friendly connectors',
        'lexical_replacements' => $lexicalReplacements,
        'rules' => [
            ['type' => 'contractions', 'data' => $contractions],
            [
                'type' => 'patterns',
                'data' => [
                    '/\\bkind of\\b/i'     => 'kinda',
                    '/\\bsort of\\b/i'     => 'sorta',
                    '/\\bin practice\\b/i' => 'in real life',
                ],
            ],
            [
                'type' => 'sentence_prefix',
                'data' => [
                    'phrases'     => [
                        'To be honest, ',
                        'Honestly, ',
                        'In my experience, ',
                        "If I'm being real, ",
                    ],
                    'pattern'     => '/(^|\\n)(\\p{Lu}[^\\.!?]{10,80}[\\.!?])/mu',
                    'max'         => 2,
                    'min_gap'     => 420,
                    'offset_key'  => '__ai_humanizer_offset',
                    'chance'      => 25,
                    'avoid_starts'=> '/^\\s*(Honestly|To be honest|In my experience|If I\'m being real)\\b/iu',
                ],
            ],
        ],
    ],
    'engineer' => [
        'title' => 'Technical / Engineering',
        'description' => 'Tightens wording and inserts precise qualifiers',
        'lexical_replacements' => $lexicalReplacements,
        'rules' => [
            [
                'type' => 'patterns',
                'data' => [
                    '/\\bworks well\\b/i'     => 'works reliably',
                    '/\\bvery important\\b/i' => 'critical',
                    '/(^|\\s)\\breally\\b(?=\\s|[\\.!?,;:])/i' => '$1',
                    '/(^|\\s)\\bquite\\b(?=\\s|[\\.!?,;:])/i'  => '$1',
                    '/\\bthings\\b/i'         => 'details',
                    '/\\bstuff\\b/i'          => 'details',
                ],
            ],
            ['type' => 'cleanup_spacing'],
            [
                'type' => 'engineer_clause',
                'data' => [
                    'phrases'   => [
                        ' In practice, ',
                        ' In real deployments, ',
                        ' Under the hood, ',
                        ' From a systems point of view, ',
                    ],
                    'pattern'   => '/(^|\\n)(\\p{Lu}[^\\.!?]{15,120}[\\.!?])/mu',
                    'max'       => 2,
                    'min_gap'   => 520,
                    'offset_key'=> '__ai_humanizer_offset_engineer',
                    'chance'    => 25,
                    'skip_if'   => '/\\b(In practice|In real deployments|Under the hood|From a systems point of view)\\b/iu',
                ],
            ],
        ],
    ],
    'academic' => [
        'title' => 'Academic / Formal Writing',
        'description' => 'Increases hedging and formal transitions',
        'lexical_replacements' => $lexicalReplacements,
        'rules' => [
            [
                'type' => 'patterns',
                'data' => [
                    '/\\breally\\b/i' => '',
                    '/\\bvery\\b/i'   => '',
                    '/\\bquite\\b/i'  => '',
                    '/\\bmany\\b/i'   => 'numerous',
                    '/\\bshows\\b/i'  => 'demonstrates',
                ],
            ],
            [
                'type' => 'hedges',
                'data' => [
                    'phrases'   => [
                        ' to some extent',
                        ', at least in part',
                        ', in many cases',
                        ', in practice',
                    ],
                    'pattern'   => '/(^|\\n)(\\p{Lu}[^\\.!?]{20,160}[\\.!?])/mu',
                    'max'       => 2,
                    'min_gap'   => 380,
                    'offset_key'=> '__ai_humanizer_offset_academic',
                    'chance'    => 30,
                    'min_length'=> 70,
                    'avoid'     => '/\\b(to some extent|at least in part|in many cases|in practice|may|might|could|likely|suggests|appears|approximately|generally|often)\\b/iu',
                ],
            ],
        ],
    ],
    'marketing' => [
        'title' => 'Sales / Marketing',
        'description' => 'Emphasizes benefits and snappier phrasing',
        'lexical_replacements' => $lexicalReplacements,
        'rules' => [
            [
                'type' => 'patterns',
                'data' => [
                    '/\\busers\\b/i'  => 'your team',
                    '/\\bproblem\\b/i'=> 'pain point',
                    '/\\bfast\\b(?!\\s+and\\s+efficient)\\b(?![^\\.!?]{0,40}\\b(not|never|slow|slower|issue|issues|problem|problems|delay|delays|bug|bugs|error|errors)\\b)/i'
                        => 'fast and efficient',
                    '/(?<!\\bnot\\s)\\buseful\\b(?![^\\.!?]{0,40}\\b(not|never|issue|issues|problem|problems|limitation|limitations|drawback|drawbacks|bug|bugs|error|errors)\\b)/i'
                        => 'highly useful',
                ],
            ],
            [
                'type' => 'sales_lines',
                'data' => [
                    'phrases' => [
                        ' That means you get real, practical value.',
                        ' So you can focus on what actually matters.',
                        ' The result is a smoother experience for you and your team.',
                        ' It’s a simple change that can make a big impact.',
                    ],
                    'pattern' => '/([\\.!?])(\\s+|$)/u',
                    'chance'  => 20,
                    'max'     => 1,
                    'avoid'   => '/That means you get real, practical value|focus on what actually matters|smoother experience for you and your team|simple change that can make a big impact/iu',
                ],
            ],
        ],
    ],
];
