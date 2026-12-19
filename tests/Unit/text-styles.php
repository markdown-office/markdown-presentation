<?php

declare(strict_types=1);

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\MalformedTextStyle;
use MarkdownPresentation\Exception\MalformedTheme;
use MarkdownPresentation\Exception\UnknownFont;
use MarkdownPresentation\Exception\UnknownTextStyle;
use MarkdownPresentation\Render\PresentationRenderer;
use MarkdownPresentation\Tests\Support\Doctest;
use MarkdownPresentation\Tests\Support\Pptx;
use MarkdownPresentation\Tests\Support\Scratch;
use MarkdownPresentation\Tests\Support\ThemeDirectory;
use MarkdownPresentation\Theme\TextStyle;
use MarkdownPresentation\Theme\ThemeLoader;

/**
 * The theme the text-style tests below draw with.
 *
 * A directory of its own, because the styles are what these tests are about and a theme
 * that shipped with one would put a second claim into every assertion. The accent is
 * named here rather than left to the library's defaults, so that a colour in the file is a
 * colour the test wrote down.
 */
const TEXT_STYLE_THEME = "name: Acme\ncolors:\n  accent1: \"#6D4BD1\"\n";

/**
 * The box the wordmark is drawn in, which has a colour of its own.
 *
 * The size and the position are the deck's own, because the claim is about the
 * colours and not about the geometry: a box that carries a colour of its own is the case
 * the feature answers.
 */
const WORDMARK_BOX = 'left=4.5% top=3.9% width=30% height=5% fill=none padding=0 color=FFFFFF font-size=11';

/**
 * A theme directory whose own file carries the named styles, or carries none at all.
 */
function textStyleTheme(?string $styles): string
{
    $theme = TEXT_STYLE_THEME;

    if ($styles !== null) {
        $theme .= "textStyles:\n" . preg_replace('/^/m', '  ', rtrim($styles, "\n")) . "\n";
    }

    return ThemeDirectory::create(['theme.yml' => $theme], 'text-style');
}

/**
 * A deck drawn in a directory of its own, so that the theme it names is the one beside it.
 */
function styledDeck(string $markdown, string $directory): Pptx
{
    $deck = (new DeckParser())->parse($markdown);
    $path = Scratch::file('deck.pptx', '');

    (new PresentationRenderer($directory))->render($deck, $path);

    return Pptx::open($path);
}

/**
 * A deck whose one slide is a wordmark in a box, and the theme it is drawn with.
 *
 * @return array{0: string, 1: string} The deck and the directory it is drawn in.
 */
function wordmark(?string $styles, string $word): array
{
    return [
        sprintf(
            "---\ntheme: ./theme.yml\n---\n\n:::content{%s}\nAcme %s\n:::\n",
            WORDMARK_BOX,
            $word,
        ),
        textStyleTheme($styles),
    ];
}

/**
 * The runs of a slide, as the text of each and the colour and size it is drawn at.
 *
 * Read off the file rather than off the writer, because the claim is about what a reader
 * sees: the colour of a word and the size of a word are two facts about the run, and the
 * run is what the file holds.
 *
 * @return array<string, array{colour: string, size: ?int}>
 */
function runColours(Pptx $pptx, int $slide = 1): array
{
    $runs = [];

    // Split at each run rather than matching one: the shape's own fill carries a colour
    // too, and it is not a run.
    foreach (preg_split('#(?=<a:r>)#', $pptx->part("ppt/slides/slide{$slide}.xml")) ?: [] as $run) {
        if (preg_match('#<a:srgbClr val="([0-9A-Fa-f]{6})"#', $run, $colour) !== 1) {
            continue;
        }

        if (preg_match('#<a:t>(?:<!\[CDATA\[)?(.*?)(?:\]\]>)?</a:t>#s', $run, $text) !== 1) {
            continue;
        }

        preg_match('#<a:rPr[^>]*\ssz="(\d+)"#', $run, $size);

        $runs[$text[1]] = [
            'colour' => $colour[1],
            'size' => isset($size[1]) ? (int) $size[1] / 100 : null,
        ];
    }

    return $runs;
}

/**
 * The run a word is drawn in, as the file holds it.
 */
function runXml(Pptx $pptx, string $text, int $slide = 1): string
{
    foreach (preg_split('#(?=<a:r>)#', $pptx->part("ppt/slides/slide{$slide}.xml")) ?: [] as $run) {
        if (str_contains($run, $text)) {
            return $run;
        }
    }

    return '';
}

/**
 * A deck drawn in a directory of its own, and the renderer that drew it.
 *
 * The renderer rather than the file, because the claim is about the report of the faces it
 * could not measure, and that report is on the renderer.
 */
function styledRenderer(string $markdown, string $directory, bool $strict = false): PresentationRenderer
{
    $deck = (new DeckParser())->parse($markdown);
    $path = Scratch::file('deck.pptx', '');

    $renderer = new PresentationRenderer($directory, strict: $strict);
    $renderer->render($deck, $path);

    return $renderer;
}

/**
 * A deck whose one slide is a word in a box that names a face of its own.
 */
function wordmarkIn(string $face): string
{
    return sprintf(
        "---\ntheme: ./theme.yml\n---\n\n:::content{left=10%% top=10%% width=30%% height=10%% font-size=11 font-family=%s}\nAcme\n:::\n",
        $face,
    );
}

it('colours a word inside a box that has a colour of its own', function () {
    // The wordmark of a deck: two words, two colours, one box. A box carried
    // one colour before, so the wordmark was two boxes.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 11],
    ]);
});

it('draws the raw form, which names no style of its own', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':style[Corp]{color=6D4BD1}');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 11],
    ]);
});

it('overrides the named style\'s value for the property it names, and for that one only', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n  size: 20\n", ':brand[Corp]{size=30}');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 30],
    ]);
});

it('draws a named style on a slide that lays values over the theme', function () {
    // The named styles are the theme's own and not among the values a slide may lay over
    // it, so a slide that lays values over the theme keeps them: they travel beside the
    // round trip rather than among the values it carries. The colour the style names is
    // resolved against the slide's own theme, so the accent the slide moved is the accent
    // the word is drawn in.
    $directory = textStyleTheme("brand:\n  color: accent1\n");

    $deck = sprintf(
        "---\ntheme: ./theme.yml\ntheme-variables:\n  colors:\n    accent1: \"#123456\"\n---\n\n:::content{%s}\nAcme :brand[Corp]\n:::\n",
        WORDMARK_BOX,
    );

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '123456', 'size' => 11],
    ]);
});

it('sets the weight a style names, and leaves the rest of the run to the box', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n  bold: true\n", ':brand[Corp]');

    expect(styledDeck($deck, $directory)->part('ppt/slides/slide1.xml'))
        ->toMatch('#<a:r>\s*<a:rPr[^>]*\bb="1"[^>]*>(?:(?!</a:rPr>).)*<a:srgbClr val="6D4BD1">#s');
});

it('refuses a style the theme does not have, and names the styles it has', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\nmuted:\n  color: lt2\n", ':nope[Corp]');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(UnknownTextStyle::class, 'The styles are: brand, muted.');
});

it('checks only names the installed parser recognises as styles', function (string $word) {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", $word);

    $version = Composer\InstalledVersions::getVersion('markdown-office/commonmark-generic-directives');
    if (version_compare($version, '0.5.0', '<')) {
        expect(fn () => styledDeck($deck, $directory))->toThrow(UnknownTextStyle::class);

        return;
    }

    expect(styledDeck($deck, $directory)->part('ppt/slides/slide1.xml'))->toContain($word);
})->with([':nope', ':nope{bold}']);

it('draws a style the theme spells with a capital letter, whichever case the deck writes it in', function () {
    // A style's name is a word to a reader, and `:Brand[Corp]` and `:brand[Corp]` are
    // the same word written twice — the directives package folds the names of the
    // directives themselves the same way.
    [$deck, $directory] = wordmark("Brand:\n  color: accent1\n", ':brand[Corp]');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 11],
    ]);

    [$deck, $directory] = wordmark("Brand:\n  color: accent1\n", ':Brand[Corp]');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 11],
    ]);

    // The refusal names the style as the theme spells it, because that is the spelling the
    // author has to change.
    [$deck, $directory] = wordmark("Brand:\n  color: accent1\nmuted:\n  color: lt2\n", ':nope[Corp]');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(UnknownTextStyle::class, 'The styles are: Brand, muted.');
});

it('refuses an attribute a text style does not read, and names the attributes it reads', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{colour=accent1}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(
            MalformedTextStyle::class,
            'The attributes are: color, size, font, bold, italic, underline, strike, highlight.',
        );
});

it('reads every attribute the vocabulary names', function () {
    // The theme file's vocabulary and the reader's are two lists, and an attribute in the
    // first and not in the second is one the reader refuses — or, worse, applies as the
    // last property it knows. Each name has to set the property it names and no other.
    $values = [
        'color' => 'accent1',
        'size' => '18',
        'font' => 'Inter',
        'bold' => 'true',
        'italic' => 'true',
        'underline' => 'true',
        'strike' => 'true',
    ];

    $properties = [
        'color' => '#<a:srgbClr val="6D4BD1"#',
        'size' => '#\bsz="1800"#',
        'font' => '#<a:latin typeface="Inter"#',
        'bold' => '#\bb="1"#',
        'italic' => '#\bi="1"#',
        'underline' => '#\bu="sng"#',
        'strike' => '#\bstrike="sngStrike"#',
    ];

    foreach (TextStyle::ATTRIBUTES as $attribute) {
        if ($attribute === TextStyle::UNSUPPORTED) {
            continue;
        }

        expect($values)->toHaveKey($attribute)
            ->and($properties)->toHaveKey($attribute);

        [$deck, $directory] = wordmark(
            "brand:\n  color: accent1\n",
            sprintf(':brand[Corp]{%s=%s}', $attribute, $values[$attribute]),
        );

        $run = runXml(styledDeck($deck, $directory), 'Corp');

        expect($run)->toMatch($properties[$attribute]);

        // The strike is the one an attribute nobody reads would be applied as, so it is the
        // one to look at: an attribute that is not a strike must not set one.
        if ($attribute !== 'strike') {
            expect($run)->not->toMatch('#\bstrike="sngStrike"#');
        }
    }
});

it('draws a label that holds Markdown, because the label is parsed as inline Markdown', function () {
    // The label is parsed as inline Markdown, so the asterisks are markup rather than
    // characters: the word is drawn in the style and in bold, and the asterisks are
    // not in the deck at all.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[**Corp**]');

    $pptx = styledDeck($deck, $directory);

    expect(runColours($pptx))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 11],
    ])->and(runXml($pptx, 'Corp'))->toContain('b="1"');
});

it('draws a label holding a strong emphasis written with two underscores', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[__Corp__]');

    $pptx = styledDeck($deck, $directory);

    expect(runColours($pptx))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 11],
    ])->and(runXml($pptx, 'Corp'))->toContain('b="1"');
});

it('draws a label holding a strong emphasis CommonMark does not call one', function () {
    // A delimiter run that opens an emphasis may not be followed by whitespace, and one that
    // closes it may not be preceded by whitespace: `__ Corp__` and `** text**` are text,
    // and a label holding one is drawn as it was written.
    [$deck, $directory] = wordmark(
        "brand:\n  color: accent1\n",
        ':brand[__ Corp__] a :brand[** text**] b :brand[**Corp **]',
    );

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        '__ Corp__' => ['colour' => '6D4BD1', 'size' => 11],
        ' a ' => ['colour' => 'FFFFFF', 'size' => 11],
        '** text**' => ['colour' => '6D4BD1', 'size' => 11],
        ' b ' => ['colour' => 'FFFFFF', 'size' => 11],
        '**Corp **' => ['colour' => '6D4BD1', 'size' => 11],
    ]);
});

it('draws a label holding a strikethrough, because the tildes are markup', function () {
    // `~~struck~~` is GFM rather than CommonMark, and the deck's own parser has it, so
    // the tildes are a strikethrough rather than two characters in a word.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[~~Corp~~]');

    $pptx = styledDeck($deck, $directory);

    expect(runColours($pptx))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '6D4BD1', 'size' => 11],
    ])->and(runXml($pptx, 'Corp'))->toContain('strike="sngStrike"');
});

it('draws a label holding a bare marker, because a marker is a character', function () {
    // `2 * 3` and `snake_case` are ordinary text. A rule that refused every label holding
    // a marker would refuse correct decks all day.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[2 * 3] snake_case');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        '2 * 3' => ['colour' => '6D4BD1', 'size' => 11],
        ' snake_case' => ['colour' => 'FFFFFF', 'size' => 11],
    ]);
});

it('refuses a label with no text in it, because a style needs some', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[]');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'with no text');
});

it('refuses the raw form written without an attribute, because it says nothing', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':style[Corp]');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'which says nothing');
});

it('refuses a highlight, which this half does not draw', function () {
    // PHPPresentation's font has no highlight setter, so a highlight would need a pass
    // over the written package. Accepting the attribute and dropping it would be a deck
    // that renders and shows something the author did not write.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{highlight=FFFF00}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'a highlight, which the slides half does not draw');
});

it('draws a deck whose theme names no text styles at all', function () {
    // The words are one run, because there is nothing to tell them apart: a style is what
    // makes a word a run of its own.
    [$deck, $directory] = wordmark(null, 'Corp');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme Corp' => ['colour' => 'FFFFFF', 'size' => 11],
    ]);
});

it('refuses a named style against a theme that has no text styles', function () {
    [$deck, $directory] = wordmark(null, ':brand[Corp]');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(UnknownTextStyle::class, 'The theme has no text styles');
});

it('draws a word in a named style a shipped theme brings', function () {
    // A shipped theme is the one a deck can name without carrying a theme of its own, and
    // one of them brings the named styles, so the form can be tried without one.
    $deck = sprintf(
        "---\ntheme: corporate-dark\n---\n\n:::content{%s}\nAcme :brand[Corp]\n:::\n",
        WORDMARK_BOX,
    );

    expect(runColours(styledDeck($deck, Scratch::directory())))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => '89B4FA', 'size' => 11],
    ]);
});

it('reports a face a word names that there is no table for, and not one there is a table for', function () {
    // A face a word writes for itself is drawn in it and measured in it, and a face with
    // no table of advance widths is measured with the reference face's widths — which are
    // not its own. Nothing said so before, and the promise the metrics work makes is that
    // a face that was not measured says something.
    [$deck, $directory] = wordmark(
        "brand:\n  color: accent1\n",
        ':style[Corp]{font=Inter} and :style[Shop]{font="Comic Sans MS"}',
    );

    expect(styledRenderer($deck, $directory)->unknownFonts())->toBe([
        ['face' => 'Comic Sans MS', 'where' => 'a font attribute on slide 1'],
    ]);
});

it('reports a face a word names once, however many words name it', function () {
    // A deck that writes the face on twenty words is one place, and one entry: the words
    // are on one slide and the attribute is the same one.
    [$deck, $directory] = wordmark(
        "brand:\n  color: accent1\n",
        ':style[Corp]{font="Comic Sans MS"} and :style[Shop]{font="Comic Sans MS"}',
    );

    expect(styledRenderer($deck, $directory)->unknownFonts())->toBe([
        ['face' => 'Comic Sans MS', 'where' => 'a font attribute on slide 1'],
    ]);
});

it('refuses a deck whose word names a face it cannot measure when the renderer is strict', function () {
    // Strict is for a caller that would rather have no file than a file whose text was
    // measured with another face's widths, and the message says where the face was named.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':style[Corp]{font="Comic Sans MS"}');

    expect(fn () => styledRenderer($deck, $directory, strict: true))
        ->toThrow(UnknownFont::class, 'The face "Comic Sans MS" has no table of advance widths')
        ->toThrow(UnknownFont::class, 'It is named by a font attribute on slide 1');
});

it('draws a link in a text style in the style\'s colour and keeps it underlined', function () {
    // The style is the more particular statement, so the link takes the style's colour
    // rather than the theme's hyperlink colour; the underline stays, so the word is still
    // a link to a reader. The reference says so too, because a reader would otherwise take
    // the theme's hyperlink colour for every link there is.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", '[:brand[Corp]](https://example.com)');

    $run = runXml(styledDeck($deck, $directory), 'Corp');

    expect($run)->toMatch('#<a:srgbClr val="6D4BD1">#')
        ->and($run)->toMatch('#\bu="sng"#')
        ->and($run)->toMatch('#<a:hlinkClick#');

    $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');

    preg_match('/### Inline styles(.*?)^### /ms', $readme, $section);

    expect($section[1] ?? '')->toContain("the style's colour")
        ->and($section[1] ?? '')->toContain('underline');
});

it('says in the reference that the round trip does not keep a text style', function () {
    // The page is wrong the moment this lands unless it says so: a deck read back out has
    // neither the named style nor the colour, and a reader who is not told that reads the
    // missing colour as a fault in the reader.
    $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');

    preg_match('/### What the round trip does not keep(.*?)^## /ms', $readme, $section);

    expect($section[1] ?? '')->toContain('a text style')
        ->and($section[1] ?? '')->toContain('without the colour it was drawn in');
});

it('draws every flag an attribute names, and the face it names', function () {
    // A bare attribute asks for the attribute rather than for its value, which is a thing
    // only a flag can be: `{bold}` is a word set in bold.
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{font=Inter bold italic underline strike}');

    $run = runXml(styledDeck($deck, $directory), 'Corp');

    expect($run)->toMatch('#\bb="1"#')
        ->and($run)->toMatch('#\bi="1"#')
        ->and($run)->toMatch('#\bu="sng"#')
        ->and($run)->toMatch('#\bstrike="sngStrike"#')
        ->and($run)->toMatch('#<a:latin typeface="Inter"#');
});

it('refuses a bare attribute that is not a flag, because it has no value in it', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{size}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'A bare attribute asks for the attribute rather than for its value');
});

it('takes the colour of the box where a style names none of its own', function () {
    [$deck, $directory] = wordmark("brand:\n  bold: true\n", ':brand[Corp]');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme ' => ['colour' => 'FFFFFF', 'size' => 11],
        'Corp' => ['colour' => 'FFFFFF', 'size' => 11],
    ]);
});

it('takes the colour of the box where a style names no colour of its own', function () {
    // A style that says "no colour of my own" is a style that says nothing, and a word in
    // it is the word beside it: one run rather than two.
    [$deck, $directory] = wordmark("brand:\n  color: none\n", ':brand[Corp]');

    expect(runColours(styledDeck($deck, $directory)))->toBe([
        'Acme Corp' => ['colour' => 'FFFFFF', 'size' => 11],
    ]);
});

it('draws a word in the face a style names', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n  font: Inter\n", ':brand[Corp]');

    expect(runXml(styledDeck($deck, $directory), 'Corp'))->toMatch('#<a:latin typeface="Inter"#');
});

it('measures a placed box in the face it is drawn in', function () {
    // A box with a `font-family` of its own is drawn in it, and a box measured in another
    // face is measured for type it does not draw: the words wrap where the other face
    // wraps them, and the box comes out the wrong height for what is in it.
    $directory = textStyleTheme(null);
    $words = str_repeat('Acme Corp ', 8);

    $wanted = function (string $face) use ($directory, $words): int {
        $deck = sprintf(
            "---\ntheme: ./theme.yml\n---\n\n:::content{left=10%% top=10%% width=860px height=20px font-size=18 font-family=%s}\n%s\n:::\n",
            $face,
            $words,
        );

        $renderer = new PresentationRenderer($directory);
        $renderer->render((new DeckParser())->parse($deck), Scratch::file('deck.pptx', ''));

        return $renderer->overflows()[0]['wanted'] ?? 0;
    };

    // Calibri is the theme's body face and Arial Narrow is narrower, so the same words
    // wrap into fewer lines in it and the box is shorter. Eight repetitions of the two
    // words fit on one line in Arial Narrow and take two in Calibri.
    expect($wanted('"Arial Narrow"'))->toBeLessThan($wanted('Calibri'));
});

it('measures a word in the face a style names', function () {
    // The face a word is drawn in is the face it is measured in, for the same reason the
    // box's own face is: a word measured in another face wraps where the other face wraps
    // it, and the box comes out the wrong height for what is in it.
    $directory = textStyleTheme("brand:\n  font: \"Arial Narrow\"\n");
    $word = str_repeat('Corp', 110);

    $wanted = function (string $word) use ($directory): int {
        $deck = sprintf(
            "---\ntheme: ./theme.yml\n---\n\n:::content{left=0 top=0 width=870px height=20px font-size=18}\n%s\n:::\n",
            $word,
        );

        $renderer = new PresentationRenderer($directory);
        $renderer->render((new DeckParser())->parse($deck), Scratch::file('deck.pptx', ''));

        return $renderer->overflows()[0]['wanted'] ?? 0;
    };

    // Arial Narrow is narrower than the theme's body face, so the same word takes fewer
    // lines in it and the box is shorter. A hundred and ten repetitions fit on one line
    // in Arial Narrow and take two in Calibri.
    expect($wanted(':brand[' . $word . ']'))->toBeLessThan($wanted($word));
});

it('reports a face a text style names that there is no table for', function () {
    // A text style's `font` is a face the theme names, and a face with no table of its own
    // is measured with the reference face's widths — which are not that face's. The report
    // is where that is said, and it names the style, because the face alone does not say
    // where to change it.
    [$deck, $directory] = wordmark("brand:\n  font: \"Comic Sans MS\"\n", ':brand[Corp]');

    expect(styledRenderer($deck, $directory)->unknownFonts())->toBe([
        ['face' => 'Comic Sans MS', 'where' => 'the text style "brand"'],
    ]);
});

it('reports a face a placed box names that there is no table for', function () {
    // A box with a `font-family` of its own is drawn in it, and the face is in the deck
    // rather than in the theme — so it is asked about once the deck has been read, and the
    // report names the box and the slide it is on.
    $directory = textStyleTheme(null);

    expect(styledRenderer(wordmarkIn('"Comic Sans MS"'), $directory)->unknownFonts())->toBe([
        ['face' => 'Comic Sans MS', 'where' => 'the "content" box on slide 1'],
    ]);
});

it('reports a face two boxes of the same kind name once', function () {
    // Two boxes of the same kind on one slide are two boxes and one place — the place being
    // where to go and change it — so the report names the face once rather than twice.
    $directory = textStyleTheme(null);

    $deck = sprintf(
        "---\ntheme: ./theme.yml\n---\n\n:::content{left=10%% top=10%% width=30%% height=10%% font-size=11 font-family=\"Comic Sans MS\"}\nOne\n:::\n\n:::content{left=50%% top=10%% width=30%% height=10%% font-size=11 font-family=\"Comic Sans MS\"}\nTwo\n:::\n",
    );

    expect(styledRenderer($deck, $directory)->unknownFonts())->toBe([
        ['face' => 'Comic Sans MS', 'where' => 'the "content" box on slide 1'],
    ]);
});

it('reports no face for a text style and a box that name faces there are tables for', function () {
    // A face there is a table for is not a finding, and neither is one the theme names by
    // its own slot: a style that says `font: heading` is the theme's heading face, which the
    // theme has already said.
    [$deck, $directory] = wordmark("brand:\n  font: Inter\n", ':brand[Corp]');

    expect(styledRenderer($deck, $directory)->unknownFonts())->toBe([])
        ->and(styledRenderer(wordmarkIn('Inter'), $directory)->unknownFonts())->toBe([])
        ->and(styledRenderer(wordmarkIn('heading'), $directory)->unknownFonts())->toBe([]);
});

it('refuses a deck whose text style names a face it cannot measure when the renderer is strict', function () {
    // Strict is for a caller that would rather have no file than a file whose text was
    // measured with another face's widths, and the message says where the face was named.
    [$deck, $directory] = wordmark("brand:\n  font: \"Comic Sans MS\"\n", ':brand[Corp]');

    expect(fn () => styledRenderer($deck, $directory, strict: true))
        ->toThrow(UnknownFont::class, 'The face "Comic Sans MS" has no table of advance widths')
        ->toThrow(UnknownFont::class, 'It is named by the text style "brand"');
});

it('refuses a deck whose placed box names a face it cannot measure when the renderer is strict', function () {
    $directory = textStyleTheme(null);

    expect(fn () => styledRenderer(wordmarkIn('"Comic Sans MS"'), $directory, strict: true))
        ->toThrow(UnknownFont::class, 'The face "Comic Sans MS" has no table of advance widths')
        ->toThrow(UnknownFont::class, 'It is named by the "content" box on slide 1');
});

it('leaves a word unbold where a style says it is not bold', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{bold=false}');

    $run = runXml(styledDeck($deck, $directory), 'Corp');

    expect($run)->not->toMatch('#\bb="1"#')
        ->and($run)->toMatch('#<a:srgbClr val="6D4BD1"#');
});

it('leaves a word to the weight of its block where a style says it carries none of its own', function () {
    // `false` is not "off": it is "not set on the run", so the run takes the weight of the
    // block it is in — which is how the Word half reads it too, because a run cannot be
    // written with a weight of none. A heading is bold, so the word is bold.
    $directory = textStyleTheme("brand:\n  color: accent1\n  bold: true\n");

    $deck = sprintf(
        "---\ntheme: ./theme.yml\ntitle: A slide\n---\n\n:::content{%s}\n## A :brand[heading]{bold=false}\n:::\n",
        WORDMARK_BOX,
    );

    $run = runXml(styledDeck($deck, $directory), 'heading');

    expect($run)->toMatch('#\bb="1"#')
        ->and($run)->toMatch('#<a:srgbClr val="6D4BD1"#');
});

it('refuses a colour that is not a colour', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{color=chartreuse}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'A colour is either no colour at all (none or transparent), a role (page, ink, subtle, panel)');
});

it('refuses a size that is not a size', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{size=big}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'A size of type is a number of points');
});

it('refuses a size below half a point, because it is a box with nothing in it', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{size=0.2}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'A size of type is at least half a point');
});

it('refuses a font that is not a name', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{font=""}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'A font is a family name');
});

it('refuses a flag that is neither set nor not set', function () {
    [$deck, $directory] = wordmark("brand:\n  color: accent1\n", ':brand[Corp]{bold=maybe}');

    expect(fn () => styledDeck($deck, $directory))
        ->toThrow(MalformedTextStyle::class, 'A flag is true or false');
});

it('draws the four kinds of block a box holds, and a style in each of them', function () {
    // A heading, a paragraph, a quote and a list are the four things a frame holds, and the
    // style is drawn in every one of them.
    $directory = textStyleTheme("brand:\n  color: accent1\n");

    $deck = sprintf(
        "---\ntheme: ./theme.yml\ntitle: A slide\n---\n\n:::content{%s}\n## A :brand[heading]\n\nA :brand[paragraph].\n\n> A :brand[quote].\n\n- A :brand[item]\n:::\n",
        WORDMARK_BOX,
    );

    $pptx = styledDeck($deck, $directory);
    $colours = runColours($pptx);

    expect($pptx->texts(1))->toBe([
        'A slide',
        'A ',
        'heading',
        'A ',
        'paragraph',
        '.',
        'A ',
        'quote',
        '.',
        'A ',
        'item',
    ])
        ->and($colours['heading']['colour'])->toBe('6D4BD1')
        ->and($colours['paragraph']['colour'])->toBe('6D4BD1')
        ->and($colours['quote']['colour'])->toBe('6D4BD1')
        ->and($colours['item']['colour'])->toBe('6D4BD1');
});

/**
 * The text the parser reads in a label, with the markup taken out of it.
 *
 * CommonMark with GFM's strikethrough, which is what both halves read, and read
 * here rather than through the half under test: the claim is that the half draws
 * what the parser reads, and a parser asked by the half cannot say so.
 */
function labelText(string $label): string
{
    $environment = new Environment();
    $environment->addExtension(new CommonMarkCoreExtension());
    $environment->addExtension(new StrikethroughExtension());

    $document = (new MarkdownParser($environment))->parse($label);

    $text = '';

    $walk = static function (Node $node) use (&$walk, &$text): void {
        if ($node instanceof Text || $node instanceof Code) {
            $text .= $node->getLiteral();

            return;
        }

        foreach ($node->children() as $child) {
            $walk($child);
        }
    };

    $walk($document);

    return $text;
}

it('draws every label the way the parser reads it', function () {
    // The corpus is the list of labels a text style may be given and what the parser
    // makes of each one. The label is parsed as inline Markdown, so what the half
    // draws is what the parser reads: the markup is gone from a label the parser
    // reads as Markdown, and it is kept in one it does not.
    //
    // A label the directive grammar cannot carry — one with a bracket in it — is left
    // out: the grammar says a label holds no brackets at all.
    $directory = textStyleTheme("brand:\n  color: accent1\n");
    $labels = file(dirname(__DIR__) . '/fixtures/labels.txt', FILE_IGNORE_NEW_LINES) ?: [];
    $wrong = [];
    $drawn = 0;

    foreach ($labels as $line) {
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        [$marker, $label] = array_pad(explode(' ', $line, 2), 2, '');

        if (str_contains($label, '[') || str_contains($label, ']')) {
            continue;
        }

        $deck = (new DeckParser())->parse(sprintf("---\ntheme: ./theme.yml\n---\n\n:brand[%s]\n", $label));
        $path = Scratch::file('deck.pptx', '');

        try {
            (new PresentationRenderer($directory))->render($deck, $path);
        } catch (Throwable $failure) {
            $wrong[] = sprintf('%s: the half refused it: %s', $label, $failure->getMessage());

            continue;
        }

        // The text of the runs the label made, which is the label with the markup the
        // parser found in it taken out.
        $text = implode('', Pptx::open($path)->texts(1));
        $want = $marker === 'text' ? $label : labelText($label);

        if ($text !== $want) {
            $wrong[] = sprintf('%s: the half drew "%s", the parser reads "%s"', $label, $text, $want);
        }

        $drawn++;
    }

    expect($wrong)->toBe([])
        ->and($drawn)->toBeGreaterThan(0);
});

