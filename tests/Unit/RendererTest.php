<?php

/**
 * UAMSWeb\Flowchart\Renderer and templates/flowchart.php (docs/SPEC.md, section 7, cases 5 to 7 and 9).
 *
 * @see includes/Renderer.php
 */

declare(strict_types=1);

use Brain\Monkey\Functions;
use UAMSWeb\Flowchart\Checker;
use UAMSWeb\Flowchart\Fingerprint;
use UAMSWeb\Flowchart\Model\Problem;
use UAMSWeb\Flowchart\Model\Warning;
use UAMSWeb\Flowchart\Renderer;
use UAMSWeb\Flowchart\Sanitizer;
use UAMSWeb\Flowchart\Tests\Support\Fixtures;

beforeEach(function (): void {
    Functions\stubTranslationFunctions();
    Functions\stubEscapeFunctions();
});

/**
 * Render a set of attributes as the block would, with a fixed id prefix.
 *
 * @param  array<string, mixed>  $attributes
 * @param  list<string>  $notes
 */
function renderBlock(array $attributes, string $id = 'fc-ab12', array $notes = []): string
{
    $flowchart = Sanitizer::sanitize($attributes)['flowchart'];
    $wrapper = '';

    foreach (Renderer::wrapper($flowchart, $id) as $name => $value) {
        $wrapper .= sprintf(' %s="%s"', $name, htmlspecialchars($value, ENT_QUOTES));
    }

    return Renderer::render($flowchart, $notes, $id, trim($wrapper));
}

/**
 * Parse rendered markup, failing on any HTML the parser has to repair.
 */
function parseBlock(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    libxml_clear_errors();
    $document->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');
    $errors = array_filter(
        libxml_get_errors(),
        // libxml's HTML parser predates HTML5 and reports its elements as unknown
        // (code 801); the template uses two of them. Any other repair fails.
        static fn (LibXMLError $error): bool => $error->code !== 801 || preg_match('/^Tag (section|figure) invalid$/', trim($error->message)) !== 1,
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    expect(array_map(static fn (LibXMLError $error): string => trim($error->message), $errors))->toBe([]);

    return new DOMXPath($document);
}

/**
 * The nodes a query finds, failing on a query XPath rejects.
 *
 * @return list<DOMNode>
 */
function nodesOf(DOMXPath $xpath, string $query): array
{
    $list = $xpath->query($query);

    if ($list === false) {
        throw new RuntimeException('XPath rejected '.$query);
    }

    $out = [];

    foreach ($list as $node) {
        if ($node instanceof DOMNode) {
            $out[] = $node;
        }
    }

    return $out;
}

/**
 * How many nodes a query finds.
 */
function countOf(DOMXPath $xpath, string $query): int
{
    return count(nodesOf($xpath, $query));
}

/**
 * The first element a query finds, or null.
 */
function elementOf(DOMXPath $xpath, string $query): ?DOMElement
{
    $first = nodesOf($xpath, $query)[0] ?? null;

    return $first instanceof DOMElement ? $first : null;
}

/**
 * The text of the nodes a query finds, with runs of whitespace collapsed.
 *
 * @return list<string>
 */
function texts(DOMXPath $xpath, string $query): array
{
    return array_map(
        static fn (DOMNode $node): string => trim((string) preg_replace('/\s+/u', ' ', $node->textContent)),
        nodesOf($xpath, $query),
    );
}

/**
 * The referral fixture with its chart, under a fingerprint that matches its steps.
 *
 * @return array<string, mixed>
 */
function referralWithChart(): array
{
    $attributes = Fixtures::attributes('referral');
    $attributes['chart'] = base64_encode((string) file_get_contents(__DIR__.'/../Fixtures/referral.svg'));
    $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);

    return $attributes;
}

it('labels the section by its heading and lists the steps in order (case 9)', function (): void {
    $xpath = parseBlock(renderBlock(Fixtures::attributes('referral')));

    expect(texts($xpath, '//section/@aria-labelledby'))->toBe(['fc-ab12-h'])
        ->and(texts($xpath, '//section//h2[@id="fc-ab12-h"]'))->toBe(['Getting a referral to the Spine Clinic'])
        ->and(texts($xpath, '//ol[@class="uamswp-fc__steps"]/li/@id'))->toBe(['fc-ab12-s1', 'fc-ab12-s2', 'fc-ab12-s3', 'fc-ab12-s4'])
        ->and(texts($xpath, '//ol/li/p[@class="uamswp-fc__step-title"]'))->toBe([
            'Talk to your primary care provider', 'Do you have a referral?', 'Ask for a referral', 'Schedule your visit',
        ])
        ->and(texts($xpath, '//li[@id="fc-ab12-s1"]/p[@class="uamswp-fc__details"]'))->toBe(['Ask whether a spine referral is right for you.']);
});

it('links each choice to a step in the same block, and rejoins with "Then go to step 2" (case 9)', function (): void {
    $xpath = parseBlock(renderBlock(Fixtures::attributes('referral')));
    $ids = texts($xpath, '//ol/li/@id');

    foreach (texts($xpath, '//a/@href') as $href) {
        expect($ids)->toContain(substr($href, 1));
    }

    expect(texts($xpath, '//li[@id="fc-ab12-s2"]//ul[@class="uamswp-fc__choices"]/li'))->toBe([
        'If yes, go to step 4: Schedule your visit.',
        'If no, go to step 3: Ask for a referral.',
    ])
        ->and(texts($xpath, '//li[@id="fc-ab12-s3"]/p[@class="uamswp-fc__then"]'))->toBe(['Then go to step 2: Do you have a referral?'])
        ->and(texts($xpath, '//li[@id="fc-ab12-s3"]/p[@class="uamswp-fc__then"]/a/@href'))->toBe(['#fc-ab12-s2'])
        ->and(texts($xpath, '//li[@id="fc-ab12-s4"]/p[@class="uamswp-fc__then"]'))->toBe(['This is the last step.'])
        ->and(texts($xpath, '//li[@id="fc-ab12-s1"]/p[@class="uamswp-fc__then"]'))->toBe([])
        ->and(texts($xpath, '//li[@id="fc-ab12-s2"]/p[@class="uamswp-fc__then"]'))->toBe([]);
});

it('keeps element ids unique to each block on a page', function (): void {
    $html = renderBlock(Fixtures::attributes('referral'), 'fc-one').renderBlock(Fixtures::attributes('referral'), 'fc-two');
    $ids = texts(parseBlock($html), '//*/@id');

    expect($ids)->toHaveCount(10)
        ->and(array_unique($ids))->toHaveCount(10);
});

it('prints hostile text only as text (case 7)', function (): void {
    $attributes = Fixtures::attributes('hostile');
    $html = renderBlock($attributes);
    $xpath = parseBlock($html);

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('<b>')
        ->and(countOf($xpath, '//script|//b|//text'))->toBe(0)
        ->and(texts($xpath, '//h2'))->toBe([$attributes['title']])
        ->and(texts($xpath, '//p[@class="uamswp-fc__intro"]'))->toBe([$attributes['intro']])
        ->and(texts($xpath, '//ol/li/p[@class="uamswp-fc__step-title"]'))->toBe(array_column($attributes['steps'], 'title'))
        ->and(texts($xpath, '//ol/li/p[@class="uamswp-fc__details"]'))->toBe(array_column($attributes['steps'], 'details'))
        ->and(texts($xpath, '//li[@id="fc-ab12-s2"]//ul/li'))->toBe([
            '"Yes" <b>: go to step 3: click h1 "javascript:alert(1)" & style h1 fill:#f00.',
            '[No] --> `x` #35;: go to step 4: %%{init: {"theme":"dark"}}%% </text><text>.',
        ]);
});

it('writes only the attributes the markup needs, and links only within the block (case 7)', function (): void {
    $xpath = parseBlock(renderBlock(Fixtures::attributes('hostile')));
    $names = [];

    foreach (nodesOf($xpath, '//body//@*') as $attribute) {
        $names[$attribute->nodeName] = true;
    }

    expect(array_keys($names))->each->toBeIn(['class', 'aria-labelledby', 'id', 'href'])
        ->and(texts($xpath, '//a/@href'))->each->toMatch('/^#fc-ab12-s\d+$/');
});

it('shows a chart that matches its steps as a decorative image above the list', function (): void {
    $xpath = parseBlock(renderBlock(referralWithChart()));
    $image = elementOf($xpath, '//figure[@class="uamswp-fc__chart"][@aria-hidden="true"]/img');

    expect($image)->toBeInstanceOf(DOMElement::class)
        ->and($image?->getAttribute('alt'))->toBe('')
        ->and($image?->hasAttribute('alt'))->toBeTrue()
        ->and($image?->getAttribute('src'))->toStartWith('data:image/svg+xml;base64,')
        ->and((int) $image?->getAttribute('width'))->toBeGreaterThan(0)
        ->and((int) $image?->getAttribute('height'))->toBeGreaterThan(0)
        ->and(countOf($xpath, '//figure/following-sibling::ol'))->toBe(1);
});

it('shows no chart, and the whole text version, for a chart that fails its checks (cases 5 and 6)', function (array $attributes): void {
    $xpath = parseBlock(renderBlock($attributes));

    expect(countOf($xpath, '//figure|//img'))->toBe(0)
        ->and(countOf($xpath, '//ol/li'))->toBe(count($attributes['steps']));
})->with([
    'stale.json' => fn (): array => Fixtures::attributes('stale'),
    'not base64' => fn (): array => [...referralWithChart(), 'chart' => '%%%'],
    'not XML' => fn (): array => [...referralWithChart(), 'chart' => base64_encode('not xml')],
    'another root' => fn (): array => [...referralWithChart(), 'chart' => base64_encode('<html xmlns="http://www.w3.org/1999/xhtml"/>')],
    'over 200 KB' => fn (): array => [...referralWithChart(), 'chart' => base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><!--'.str_repeat('x', 204_800).'--></svg>')],
]);

it('leaves the size off an image whose chart gives none', function (): void {
    $attributes = Fixtures::attributes('referral');
    $attributes['chart'] = base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><text>x</text></svg>');
    $attributes['chartFingerprint'] = Fingerprint::of($attributes['steps']);
    $image = elementOf(parseBlock(renderBlock($attributes)), '//img');

    expect($image)->toBeInstanceOf(DOMElement::class)
        ->and($image?->hasAttribute('width'))->toBeFalse()
        ->and($image?->hasAttribute('height'))->toBeFalse();
});

it('uses the heading level, and prints no heading and no label for a block with no title', function (): void {
    $titled = parseBlock(renderBlock([...Fixtures::attributes('simple'), 'headingLevel' => 4]));
    $untitled = parseBlock(renderBlock([...Fixtures::attributes('simple'), 'title' => '']));

    expect(texts($titled, '//h4[@id="fc-ab12-h"][@class="uamswp-fc__title module-title"]/span[@class="title"]'))->toBe(['Getting a flu shot'])
        ->and(countOf($titled, '//h2'))->toBe(0)
        ->and(countOf($untitled, '//h2|//h3|//h4|//h5'))->toBe(0)
        ->and(countOf($untitled, '//section/@aria-labelledby'))->toBe(0)
        ->and(texts($titled, '//p[@class="uamswp-fc__intro"]'))->toBe(['Flu shots are free for employees.'])
        ->and(countOf($untitled, '//p[@class="uamswp-fc__intro"]'))->toBe(1)
        ->and(countOf(parseBlock(renderBlock(Fixtures::attributes('referral'))), '//p[@class="uamswp-fc__intro"]'))->toBe(0);
});

it('builds the wrapper from the background and width', function (): void {
    $flowchart = Sanitizer::sanitize(['title' => 'T', 'backgroundColor' => 'bg-gray', 'contentWidth' => 'content'])['flowchart'];

    expect(Renderer::wrapper($flowchart, 'x'))->toBe([
        'class' => 'uamswp-fc uams-module alignfull bg-gray uamswp-fc--content',
        'aria-labelledby' => 'x-h',
    ]);
});

it('prints notes only when there are some, as a note', function (): void {
    $with = parseBlock(renderBlock(Fixtures::attributes('simple'), 'fc-ab12', ['First <b>note</b>.', 'Second note.']));
    $without = parseBlock(renderBlock(Fixtures::attributes('simple')));

    expect(texts($with, '//div[@class="uamswp-fc__notes"][@role="note"]/ul/li'))->toBe(['First <b>note</b>.', 'Second note.'])
        ->and(texts($with, '//div[@class="uamswp-fc__notes"]/p'))->toBe(['Check this block:'])
        ->and(countOf($without, '//div[@class="uamswp-fc__notes"]'))->toBe(0);
});

it('prints no list for a block with no steps', function (): void {
    expect(countOf(parseBlock(renderBlock(['title' => 'T'])), '//ol'))->toBe(0);
});

/**
 * The sentences a decision's choices print, one step "Pick" with the given choices, and two more steps.
 *
 * @param  list<array{label: string, target: string}>  $choices
 * @return list<string>
 */
function choiceSentences(array $choices): array
{
    $html = renderBlock(['title' => 'T', 'steps' => [
        ['id' => 'a', 'title' => 'Pick', 'type' => 'decision', 'choices' => $choices],
        ['id' => 'b', 'title' => 'Call the clinic'],
        ['id' => 'c', 'title' => '', 'next' => 'end'],
    ]]);

    return texts(parseBlock($html), '//li[@id="fc-ab12-s1"]//ul/li');
}

it('writes a choice as "If" and one lowercase word, or as its label and a colon', function (): void {
    expect(choiceSentences([
        ['label' => 'YES', 'target' => 'b'],
        ['label' => 'Insured through Arkansas Medicaid', 'target' => 'b'],
        ['label' => "Not\tsure", 'target' => 'c'],
        ['label' => 'Émigré', 'target' => 'a'],
    ]))->toBe([
        'If yes, go to step 2: Call the clinic.',
        'Insured through Arkansas Medicaid: go to step 2: Call the clinic.',
        'Not sure: go to step 3.',
        'If émigré, go to step 1: Pick.',
    ]);
});

it('says when a choice has no step, and reads a choice with no label as "Go to"', function (): void {
    expect(choiceSentences([
        ['label' => 'Yes', 'target' => ''],
        ['label' => 'Not yet', 'target' => 'gone'],
        ['label' => '', 'target' => 'b'],
        ['label' => '', 'target' => ''],
    ]))->toBe([
        'If yes, no step is chosen yet.',
        'Not yet: no step is chosen yet.',
        'Go to step 2: Call the clinic.',
        'No step is chosen yet.',
    ]);
});

it('ends a link with a period only when the title does not end a sentence', function (string $title, string $expected): void {
    $html = renderBlock(['title' => 'T', 'steps' => [
        ['id' => 'a', 'title' => 'Start', 'next' => 'b'],
        ['id' => 'b', 'title' => 'Skip', 'next' => 'd'],
        ['id' => 'c', 'title' => 'Unused'],
        ['id' => 'd', 'title' => $title, 'next' => 'end'],
    ]]);

    expect(texts(parseBlock($html), '//li[@id="fc-ab12-s2"]/p[@class="uamswp-fc__then"]'))->toBe([$expected]);
})->with([
    ['Done', 'Then go to step 4: Done.'],
    ['Done?', 'Then go to step 4: Done?'],
    ['Done!', 'Then go to step 4: Done!'],
    ['Done.', 'Then go to step 4: Done.'],
    ['Done:', 'Then go to step 4: Done:.'],
]);

it('prints no link in a sentence that names no step', function (): void {
    $html = renderBlock(['title' => 'T', 'steps' => [
        ['id' => 'a', 'title' => 'Pick', 'type' => 'decision', 'choices' => [['label' => 'Yes', 'target' => 'b'], ['label' => 'No', 'target' => '']]],
        ['id' => 'b', 'title' => 'Done', 'next' => 'end'],
    ]]);
    $xpath = parseBlock($html);

    expect(countOf($xpath, '//a'))->toBe(1)
        ->and(texts($xpath, '//a'))->toBe(['step 2: Done'])
        ->and(countOf($xpath, '//li[@id="fc-ab12-s2"]/p[@class="uamswp-fc__then"]/a'))->toBe(0);
});

it('prints no "Then" line for a next target that is not a step', function (): void {
    $html = renderBlock(['title' => 'T', 'steps' => [['id' => 'a', 'title' => 'Start', 'next' => 'gone'], ['id' => 'b', 'title' => 'End']]]);

    expect(texts(parseBlock($html), '//li[@id="fc-ab12-s1"]/p[@class="uamswp-fc__then"]'))->toBe([]);
});

// Each Problem is built when its test runs: a class built here would load before coverage starts.
it('turns each problem into the sentence editors read', function (Problem $problem, string $expected): void {
    expect(Renderer::problem($problem))->toBe($expected);
})->with([
    [fn (): Problem => new Problem(Problem::NO_TITLE), 'Add a title. Screen reader users find the flowchart by it.'],
    [fn (): Problem => new Problem(Problem::NO_STEPS), 'Add a step.'],
    [fn (): Problem => new Problem(Problem::STEP_NO_TITLE, 4), 'Step 4 has no title. Add one.'],
    [fn (): Problem => new Problem(Problem::CHOICE_NO_LABEL, 2, 'Pick', 3), "Choice 3 of step 2, 'Pick', has no label. Add one."],
    [fn (): Problem => new Problem(Problem::CHOICE_NO_TARGET, 2, '', 1), 'Choice 1 of step 2 does not go to a step. Choose one.'],
    [fn (): Problem => new Problem(Problem::NEXT_NO_TARGET, 1, 'Start'), "Step 1, 'Start', goes to a step that is not in this flowchart. Choose another."],
    [fn (): Problem => new Problem(Problem::TOO_FEW_CHOICES, 3, 'One choice only'), "Step 3, 'One choice only', is a decision with fewer than two choices. Add a choice, or make it a step."],
    [fn (): Problem => new Problem(Problem::UNREACHABLE, 4, 'Call the clinic'), "Step 4, 'Call the clinic', cannot be reached from step 1. Point a choice or a next step to it, or remove it."],
    [fn (): Problem => new Problem(Problem::UNREACHABLE, 5, ''), 'Step 5 cannot be reached from step 1. Point a choice or a next step to it, or remove it.'],
    [fn (): Problem => new Problem(Problem::NO_END), 'No path from step 1 ends. Make at least one step the last step.'],
    [fn (): Problem => new Problem('something_else'), 'something_else'],
]);

it('names the step in every problem the Checker finds in invalid.json', function (): void {
    $problems = Checker::check(Sanitizer::sanitize(Fixtures::attributes('invalid'))['flowchart']);

    expect(array_map([Renderer::class, 'problem'], $problems))->toBe([
        "Choice 2 of step 2, 'Choose a path', does not go to a step. Choose one.",
        "Step 3, 'One choice only', is a decision with fewer than two choices. Add a choice, or make it a step.",
        'Step 4 has no title. Add one.',
        "Step 5, 'Nobody points here', cannot be reached from step 1. Point a choice or a next step to it, or remove it.",
    ]);
});

// Each Warning is built when its test runs, for the same reason as the problems above.
it('turns each warning into the sentence editors read', function (Warning $warning, string $expected): void {
    expect(Renderer::warning($warning))->toBe($expected);
})->with([
    [fn (): Warning => new Warning(Warning::STEP_INVALID, [3]), 'Entry 3 in the steps is not a step and is not shown.'],
    [fn (): Warning => new Warning(Warning::CHOICE_INVALID, [1, 'Pick', 2]), 'In step 1, "Pick", entry 2 in the choices is not a choice and is not shown.'],
    [fn (): Warning => new Warning(Warning::TOO_MANY_STEPS, [21, 'Step number 21', 20]), 'Step 21, "Step number 21", is not shown: a flowchart shows at most 20 steps.'],
    [fn (): Warning => new Warning(Warning::TOO_MANY_CHOICES, [2, 'Which campus?', 5, 'Fort Smith', 4]), 'In step 2, "Which campus?", choice 5, "Fort Smith", is not shown: a decision shows at most 4 choices.'],
    [fn (): Warning => new Warning(Warning::TITLE_TOO_LONG, [1, 80]), 'The title of step 1 is cut to 80 characters.'],
    [fn (): Warning => new Warning(Warning::DETAILS_TOO_LONG, [1, 'Start', 300]), 'The details of step 1, "Start", are cut to 300 characters.'],
    [fn (): Warning => new Warning(Warning::LABEL_TOO_LONG, [1, 'Start', 2, 40]), 'In step 1, "Start", the label of choice 2 is cut to 40 characters.'],
    [fn (): Warning => new Warning('something_else'), 'something_else'],
]);
