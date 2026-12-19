# markdown-presentation

The PowerPoint half of [markdown-office](https://github.com/markdown-office/markdown-office):
a **deck splitter**, a **theme resolver** and a **renderer** for Markdown slide decks, in
PHP with no binaries and no Office.

The separator grammar is derived from Slidev's, pinned to a commit and checked
against it on every build — see [Conformance](#conformance) for what matches, what
does not, and why.

```php
use MarkdownPresentation\Document\DeckParser;

$deck = (new DeckParser())->parse("# One\n\n---\n\n# Two\n");

foreach ($deck->slides() as $slide) {
    echo $slide->index(), ': ', $slide->title(), "\n";
}
```

```text
0: One
1: Two
```

## Installation

```sh
composer require markdown-office/markdown-presentation
```

PHP 8.2 or newer, `symfony/yaml` and `phpoffice/phppresentation` as hard dependencies: the
frontmatter of a deck and every file of a theme is YAML, and a partial parser is worse for
the machines that write them than for the people that do.

**The project that installs this one has to allow [`cweagans/composer-patches`][composer-patches].**
This library writes a few things a released PHPPresentation cannot — a table that says which
row is its header, a shape that says how round its corners are, a run of text that says what
it is, and a picture that says where it was read from — and gets them from a patch applied to
the installed package. The plugin applies that patch, and Composer runs it only when the
project allows it:

```json
{
    "config": {
        "allow-plugins": {
            "cweagans/composer-patches": true
        }
    }
}
```

Without that line the install stops with Composer's own message naming
`cweagans/composer-patches`. A deck converted against an unpatched PHPPresentation raises
`MarkdownPresentation\Exception\UnpatchedDependency`, whose message names the plugin as
well.

The patch adds these to PHPPresentation:

| Method | Needed by | What it is for |
| --- | --- | --- |
| `Table::setFirstRow` | the writer | whether the first row of a table is its header |
| `AutoShape::setRoundRectCorner` | the writer | how round the corners of a rounded rectangle are |
| `RichText::setDescription` | the writer and the reader | the description a shape carries: the writer sets it, the reader reads it back |
| `PowerPoint2007::zipPath` | the reader | the path a picture was read from, inside the package |
| `Gd::setContents` | the reader | the bytes a picture was read from, as the package holds them |
| `Fill::getGradientStops` | the writer and the reader | the stops a gradient is painted with, so that a gradient may have a colour in the middle of it |
| `GradientStop::getPosition` | the writer and the reader | where one stop of a gradient sits, so that the stops need not be spread evenly |
| `BackgroundGradient::getFill` | the writer and the reader | the gradient a background is painted with, which is the same fill a shape is painted with |
| `AbstractDrawingAdapter::setGeometry` | the writer | the shape a picture is drawn in, which is what a picture cropped to a shape is written with |

The writer is the direction that writes a `.pptx`; the reader is the direction that takes one
apart, and it reads a deck through the patched `PowerPoint2007` reader. The check asks for
all of them, in either direction, and a package that carries only some is refused
rather than half-worked. What is missing either fails somewhere else — naming a method
rather than the reason — or is quietly left out of the deck that comes back.

`ext-imagick` is optional and enables [SVG](#what-an-svg-costs-you). PowerPoint holds a
vector only beside a raster of it, so something has to draw the raster; without the
extension an SVG raises rather than going in as a picture no reader can show.

## Command line

There is none in this repository. The command line is [`mdoffice`][mdoffice], one program
for Markdown to Word and to PowerPoint, which requires this package and calls it rather
than reimplementing any of it.

Every command, every option and every default is in the
[documentation][command-line] — a chapter of its own, with the options of each half on a
page of their own — and that is where they are kept, so there is one place to look and
one place to correct.

## Splitting a deck

A deck is Markdown. Slides are separated by a line of three dashes, and each slide
may carry its own frontmatter. The deck's frontmatter is the first slide's.

```markdown
---
title: Deck
---

# One

---

# Two
```

```html
<ol class="deck">
<li class="slide" data-index="0">
<dl class="frontmatter">
<dt>title</dt><dd>Deck</dd>
</dl>
<pre># One</pre>
</li>
<li class="slide" data-index="1">
<pre># Two</pre>
</li>
</ol>
```

What the splitter produced, read through the API:

```php
use MarkdownPresentation\Document\DeckParser;

$deck = (new DeckParser())->parse("---\ntitle: Deck\n---\n\n# One\n\n---\nlayout: two-column\n---\n\n## Left\n\n::column\n\nRight.\n");

echo $deck->frontmatterValue('title'), "\n";
echo $deck->count(), " slides\n";

foreach ($deck->slides() as $slide) {
    echo $slide->index(), ' ', $slide->title(), ' level ', var_export($slide->level(), true), "\n";
}
```

```text
Deck
2 slides
0 Deck level NULL
1 Left level 2
```

The first slide's title is the deck's `title:` when the block carries one, because
that is where Slidev reads the deck's configuration from. A deck whose first slide
needs a title of its own puts a `name:` in that block instead — and `title:` wins
where a block has both.

### The dialect

This is a port of [`parseSync`](https://github.com/slidevjs/slidev/blob/main/packages/parser/src/core.ts)
in Slidev's parser, and matching it matters more than being tidy: the dialect that
models already write for Slidev is the one worth reading. The parser describes
itself, so this page does not have to:

```php
echo MarkdownPresentation\Document\DeckParser::dialect();
```

```text
A `---` line closes the slide being read.

`---` on its own, with something after it on the next line, opens a
frontmatter block that the next `---` closes. A top-level thematic break
cannot be written as a bare `---` inside a slide: `***` is one, and
`----` is not.

A fenced code block is skipped whole, so a `---` inside one cannot split
a slide. Backticks or tildes, three or more. The closing fence is the
same character, at least as long, indented no more than the opener, and
carrying nothing else. A fence that is never closed runs to the end of
the deck, so a `---` inside it does not split either.

Those are CommonMark's rules. Slidev matches the closing fence with
`startsWith` on the raw line, which is stricter in one direction and
looser in the other; `tests/fixtures/slidev/divergences.json` records
each case and why it differs.

An HTML comment is tracked across lines, so a `---` inside one cannot
split a slide either.

The first block is the deck's frontmatter. It is the first slide's, not a
block of its own: a deck that opens with a `---` block and then a slide
is one slide carrying both, and `Deck::frontmatter()` returns its keys.

`::click` and `:::click` are left in the content; they are the renderer's
step markers, not the splitter's.

A speaker note is `::note` on a line of its own, its text, and a
closing `::`, in either case. It has to be the last thing on the
slide: the closer is anchored to the end of it, so a note with
anything after it is refused rather than read. A `::note` nothing
closes is part of the slide's text, and the renderer refuses it
rather than drawing it.

Two shapes are refused rather than read:

- Frontmatter in a fenced `yaml` block. Slidev reads it as frontmatter;
  here it would be a code block, so a slide opening with one is an error.
- A `title`, `name` or `level` that is not the type it has to be.
```

Three of those lines are worth reading twice.

**A `---` inside a fence is inert.** So is one inside an HTML comment:

````markdown
# One

```
---
not a slide
---
```

---

# Two
````

````html
<ol class="deck">
<li class="slide" data-index="0">
<pre># One

```
---
not a slide
---
```</pre>
</li>
<li class="slide" data-index="1">
<pre># Two</pre>
</li>
</ol>
````

**A thematic break is `***`, not `---`.** Because `---` is a delimiter, a top-level
thematic break inside a slide cannot be written as one. Slidev behaves the same
way, and matching it keeps the dialect predictable for the models trained on it.

**An unterminated fence is not skipped.** The splitter looks for the closing fence
first and only steps over the block once it has found one, so a deck with a fence it
never closes has every line after that fence read as ordinary content — a `---` in it
splits the slide after all.

### Speaker notes

A `::note` block is a slide's speaker note, and comes off the content. `::note`
and the closing `::` each have to be on a line of their own:

```php
use MarkdownPresentation\Document\DeckParser;

$deck = (new DeckParser())->parse("# One\n\n::note\nRead this out loud.\n::\n");

echo $deck->slides()[0]->note(), "\n";
echo $deck->slides()[0]->content(), "\n";
```

```text
Read this out loud.
# One
```

A note has to be the last thing on the slide: the closer is anchored to the end of
it, so a note with anything after it is refused rather than read. The refusal says
which rule was broken, because the note was closed and a message about a missing
closer would send the author looking for one that is there:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;

try {
    (new DeckParser())->parse("# One\n\n::note\nRead this out loud.\n::\n\n## After\n");
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
Slide 1 opens a "::note" that is not the last thing on the slide. A note is "::note" on a line of its own, its text, and a closing "::" on a line of its own, and it has to come after all the content on the slide.
```

## Rendering

`PresentationRenderer` takes a split deck and writes a `.pptx`. It resolves the theme
itself, from the deck's `theme:` or from the name a caller gave it, so there is nothing to
resolve first.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$deck = (new DeckParser())->parse("---\ntheme: corporate-dark\ntitle: A deck\n---\n\n# One\n\nTwo.\n");
$path = sys_get_temp_dir() . '/deck.pptx';

(new PresentationRenderer())->render($deck, $path);

$zip = new ZipArchive();
$zip->open($path);

$parts = [];

for ($i = 0; $i < $zip->numFiles; $i++) {
    $parts[] = $zip->getNameIndex($i);
}

echo count(preg_grep('#^ppt/slides/slide\d+\.xml$#', $parts)), " slides\n";
echo str_contains($zip->getFromName('ppt/slides/slide1.xml'), 'Two.') ? "text kept\n" : "text lost\n";
preg_match('#<p:cSld name="([^"]*)"#', $zip->getFromName('ppt/slideLayouts/slideLayout1.xml'), $m);
echo 'layout: ', $m[1], "\n";
```

```text
1 slides
text kept
layout: Title and Content
```

A deck that names no theme gets the built-in `default`. That is the absence of a directive,
not a fallback from a directive that failed: a theme that does not resolve is still a failure,
and it names the themes that do.

**A theme can be named in code, and it outranks the deck's own.** A deck names a theme in
its front matter, and a program that draws several decks may want one theme for all of
them:

```php
$renderer = (new PresentationRenderer())->withTheme('corporate-dark');
```

The name is resolved through the resolver's finder when it is given, and the theme that
came back is kept: the name is asked for once, and not once for the name and once for the
deck. The deck's own `theme:` is not read — but it is checked, because a value of the wrong
type is a mistake in the deck whatever theme the deck is drawn in.

**A deck can come back as bytes.** `render()` writes the deck to a path and hands the path
back; `toString()` hands back the bytes of the same deck:

```php
$bytes = (new PresentationRenderer())->toString($deck);
```

A `.pptx` is a package, and PHP's `ZipArchive` cannot write one to memory, so the deck is
written to a file of the library's own and read back from it. Nothing of the library's is
left on the disk: neither the file the deck was written to, nor the master or the pictures
the render staged.

### What a slide becomes

Every shape of a slide is named after the kind of thing it was drawn from, so the mapping can
be read off `ppt/slides/slideN.xml` without the library:

| Markdown | Shape | Notes |
| --- | --- | --- |
| `# Heading` | `title`, then `text` | The first heading becomes the title and is not drawn twice, whatever markup it carries. A heading in the body is a paragraph of the frame around it, at the size of its level |
| A paragraph | `text` | `**bold**`, `*italic*`, `***both***`, `__bold__`, `_italic_`, `~~struck~~`, `` `code` `` and `[text](url)` are runs, not characters. A link target is checked — see [Links](#links) |
| `- a` / `1. a` | `text` | Ordered lists are numbered, not bulleted, from the number the deck writes; nesting is the indent |
| ```` ```lang ```` | `code` | Mono font, filled with `bg2`, the language in the shape's description. No colouring |
| `\| a \| b \|` under an alignment row | `table` | Alignment comes from the row; a ragged row keeps the cells it has; a cell carries the same inline markup a paragraph does. The header row is bold, filled with `bg2`, and the columns are as wide as what they hold |
| `> a` | `text` | Italic, in `tx2`, indented by a paragraph margin. Written over several lines it is one paragraph |
| `***` | `rule` | A bar in `accent1`. `---` is a slide delimiter and never reaches here |
| A line that is only `![alt](path)` | `image` | Fitted to its box, aspect kept, centred. The alt text is the shape's description, and the written path stands in where the deck named none. A path that is not a file is a failure |

A title is text like any other: a frontmatter `title: Ops **runbook**` is drawn with the
word in bold rather than as asterisks, and the deck's own `dc:title` carries the same title as
plain text, because nothing on the other end of a metadata field reads a pair of asterisks.

### One box for a run of text

A run of paragraphs, lists, headings and quotes is drawn as **one** shape holding one
paragraph each — the way a person builds a slide, by clicking into a placeholder and typing.
Three paragraphs with a list between them are one box, so clicking any of them selects all
of them, moving one moves the lot, and PowerPoint lays them out inside the one box they were
measured for rather than six boxes that might not agree about where they are.

A heading and a quote are in that box because in the file they *are* paragraphs: a heading is
one whose runs carry the heading's size, weight, face and ink, and a quote is one indented,
italic and in the quiet ink. markdown-word has always said it the same way, as `Heading1` and
`IntenseQuote` — paragraph styles positioned by the reader rather than by us.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$deck = (new DeckParser())->parse("# One\n\nFirst.\n\nSecond **bold** one.\n\n- An item.\n\nLast.\n");
$path = sys_get_temp_dir() . '/deck.pptx';
(new PresentationRenderer())->render($deck, $path);

$zip = new ZipArchive();
$zip->open($path);

foreach (preg_split('#(?=<p:sp>)#', $zip->getFromName('ppt/slides/slide1.xml')) as $shape) {
    if (preg_match('#<p:cNvPr id="\d+" name="([^"]+)"#', $shape, $name) !== 1) {
        continue;
    }

    printf("%s: %d paragraphs\n", $name[1], substr_count($shape, '<a:p>'));
}
```

```text
title: 1 paragraphs
text: 4 paragraphs
```

A rule, a table, a picture and a code block are shapes of their own, and any of them ends the
run: they are not type, or they are type with something painted behind them. A fill or a
border over part of a text frame is not something the format can express, so a code block
keeps its panel by being a box.

### The air between blocks

The gap is not one number. `block:` sets the gap **after a paragraph**, and everything else
is a fraction of it or a function of its own type, because a block reads differently
depending on what it is next to:

| Between | What decides it | At the library's own numbers |
| --- | --- | --- |
| two paragraphs | `block:` | 12px |
| two lists | a quarter of `block:` a side | 6px |
| a paragraph and a table, a code block, a rule or a picture | 0.9 of `block:` a side | 17px |
| a heading and the text above it | 0.7 em of the **heading's own size**, plus the 6px the paragraph leaves | 19px + 6px = 25px |
| a heading and the text below it | 0.35 em of the heading's size, plus the 6px the paragraph leaves | 9px + 6px = 15px |

Two of those rows are about the heading and one is about the list, and both are worth reading
twice. A heading asks for air in proportion to its own size rather than to `block:`, so at a
20pt `##` it asks for 19px above and 9px below — but the gap a reader sees is that **plus** what
the paragraph beside it leaves, which is why the row says 25px and not 19px. And the 6px is the
air between two *lists*: the items of one list are lines of one frame and are set with no gap
between them at all, which is what makes a list read as a list rather than as a run of
paragraphs.

Two things in that table are worth reading twice. A block with an edge of its own takes more
of the air than a paragraph, because the ink of a paragraph stops short of the bottom of its
box — by the text inset, and by the slack in the last line's leading — while a table's border
is drawn exactly on the edge; the same number separates a paragraph from a paragraph further
than it separates a paragraph from a table. And a heading's air is a function of how big the
heading is, so a theme with a larger `headings` scale gets more room around its headings
rather than the same room around much bigger type. It is more above than below, because a
heading belongs to the text that follows it — which is why markdown-word writes a heading's
`space before` at twice its `space after`, and puts `keepNext` on top of that.

One gap, spent once, in either of its two places: the air between two paragraphs is written
into the shape as `a:spcAft` and `a:spcBef`, and the same number is added to the cursor
between two shapes of a column. A frame measured with the gap *and* written with it is a gap
taller than the text it separates. Each paragraph carries half a gap at each end rather than
a whole one, because PowerPoint adds a paragraph's spacing before and after rather than
taking the larger of the two — a gap carried entirely on one side reads as a bigger gap above
a paragraph than below it.

The gap between two shapes is the air below the first added to the air above the second. A
block that starts a frame carries its own: a frame that opens on a heading has to clear the
heading's air, and one that opens on a paragraph has nothing to clear but the block above it.

One thing about that gap is worth knowing, because it is measured rather than assumed:
**PowerPoint spends a paragraph's spacing after every break the text contains — a newline
inside a paragraph, or the mark between two paragraphs — and not after a line the text merely
wrapped onto.** Three paragraphs written on one line each and wrapped to two apiece are
therefore six lines and two gaps, not six lines and five. The frame is measured that way, so
what it holds is exactly what it was given room for and nothing can be drawn over it. A
paragraph the writer broke across four source lines and its face wrapped to seven carries a
gap after each of its three newlines and none after any of the four wraps, which is also what
makes a per-line measurement wrong by however many lines a deck happens to wrap onto.

A frame of text that does not fit its slide is clamped to the room left and reported as one
shape, because one is what it is.

Shapes stack down the body box, each one starting where the one above it ended with the gap
the pair of them asked for. Nothing is added after the last one: room below the last shape of
a column is the column's, and spending it there is what pushes a slide off its own bottom.

A title is a box of its own above the body, and it does not grow into it: the band a title may
occupy is the room between the top it is drawn at and the top of the body box, less the air
underneath it, so a title that wraps onto a second line has its type shrunk to fit rather than
putting its second line on the first line of the body. The body is read in the same place on
every slide, which is why the title gives way and not the body.

Every block is measured before it is drawn: `Render\TextMetric` counts the lines it will
wrap to, from the advance widths of the face the theme draws the text in. There is a table
for every face the shipped themes name — Calibri, Cambria, Arial, Arial Narrow, Georgia,
Inter and Roboto — and a bold run is measured with the widths of the bold face rather than
with the upright ones made a little wider. The monospaced faces are measured by their
advance rather than by a table, because every character in one advances by the same amount:
Consolas advances by 550 units to the em, Menlo by 602 and JetBrains Mono by 600, so a code
block is measured in the face that will draw it. It is an estimate and says so: kerning is
not modelled, and a face with no table of its own is measured with the
reference face's widths — the ones every face was measured with before there were tables of
their own — and the face is named by `unknownFonts()`. Which is why every text shape is
written `a:normAutofit`. The box keeps the height the layout gave it and the reader scales
the type down to fit, so an estimate that came out a line short costs a little whitespace
instead of drawing one block over the next.

### Links

A link's target becomes a live hyperlink in the file, which means the target is not a
question about how a slide looks but about what happens when a reader clicks it. So it is
checked where the deck is read rather than when the file is opened:

| Target | Carried? | Why |
| --- | --- | --- |
| `https://…`, `http://…`, `mailto:…` | yes | a URL a reader opens in a browser or a mail client |
| `docs/notes.md`, `logo.png` | yes | a path relative to the deck; nothing on the reader's machine acts on it |
| `javascript:…`, `data:…`, `vbscript:…` | **no** | a script in every reader that renders the deck as a document, and in every pipeline that converts one to HTML |
| `\\host\share\payload.exe`, `//host/share` | **no** | an SMB connection made with no prompt. The reader's credentials go to whoever answers: an NTLM relay, and the only hyperlink here that costs a reader something to click |
| `phar://…`, `file://…` | **no** | a PHP stream wrapper and a path on the reader's own disk |

A relative target is carried rather than refused because `![alt](logo.png)` inside a
sentence is a picture this renderer draws as text, not a link: refusing every relative
target would refuse every deck that writes one.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

try {
    (new PresentationRenderer())->render(
        (new DeckParser())->parse("# One\n\n[Click me](javascript:alert(1))\n"),
        sys_get_temp_dir() . '/deck.pptx',
    );
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
The link "javascript:alert(1)" is not a URL a deck may carry. A .pptx hyperlink is followed by the person who opens it: a Windows share is a credential relay, and a javascript: target is a script in any reader that renders the deck. Write it as "https://…", "http://…" or "mailto:…".
```

The missing closing parenthesis is the link pattern's own: `[text](target)` stops at the
first `)`, which is Markdown's rule and not this library's. The message quotes what the
deck's target really was, because that is what an author greps for.

**Breaking**: a deck carrying a link target other than those refused above is one this
render now stops on. Nothing that named a URL is affected.

Emphasis is deliberately not CommonMark's. A delimiter that does not close is left as the
characters it was written as — `2 * 3` and `**unclosed` are drawn as they are, because a deck
that renders is worth more here than one that refuses a paragraph over an apostrophe. An
underscore inside a word is not a delimiter, so `snake_case_name` is a name. The asterisks
and backticks inside a code span are characters, so `` `**not bold**` `` is a code span.

Code blocks are not coloured. Nothing here lexes a language, and the fence's info string
is kept only so a reader unzipping the file can see which blocks named which language.

### Inline styles

A box carries one colour, one size and one face, and every word in it takes them or does
not. A **text style** is a name a theme gives to a set of those, and a word written in one
is drawn in it:

```markdown
:::content{left=4.5% top=3.9% width=30% height=5% fill=none padding=0 color=FFFFFF font-size=11 font-family=Calibri}
Acme :brand[Corp]
:::
```

That is one box, two words and two colours — which is the whole of what a wordmark is (a
company's name on a slide, with its mark), and what a box could not say before.

Three forms, one grammar:

| Written | Means |
| --- | --- |
| `:accent[brand]` | the word "brand" in the style the theme names `accent` |
| `:accent[brand]{color=FF0000}` | the same, with the attributes laid over the style's |
| `:style[brand]{color=FF0000}` | the word "brand" in the attributes, with no style involved |

The attributes are a closed set:

| Attribute | Carries |
| --- | --- |
| `color` | the ink: a role, a theme slot or a hex value — the same vocabulary [a shape's fill](#colour) is written in |
| `size` | the size of the type, in points |
| `font` | the family: one of the theme's own font slots or a literal |
| `bold` | the weight: `true` or `false` |
| `italic` | the slant: `true` or `false` |
| `underline` | the underline: `true` or `false` |
| `strike` | the strike: `true` or `false` |
| `highlight` | a colour behind the word — **not drawn by this half**, see below |

An attribute overrides the style for the property it names, and for that property only. A
property neither of them names is not set: the run takes it from the block it is in — the
`:::content` box's colour, the paragraph's size. Nothing is reset to a default, so a style
that sets a colour and nothing else changes the colour of a word and leaves the rest of it
alone.

A face is drawn *and* measured. The words in a box are measured with the advance widths of
the face they will be drawn in — the theme's own for a frame, the `font-family` of the box
for a placed one, and the `font` of the style for a word written in one — so a word in a
narrower face takes fewer lines and the box around it is the height it needs.

**A boolean set to `false` is not "off" but "not set".** `:brand[Corp]{bold=false}`
takes the weight off a style that has it, and the word then takes the weight of the block
it is in — a paragraph's is none and a heading's is bold. The Word half reads it the same
way, because a run cannot be written with a weight of none.

**A link in a text style keeps the style's colour.** A link with no style of its own is
drawn in the theme's `hlink`, and a link written in a text style is drawn in the style's
colour instead: the style is the more particular of the two statements. It keeps its
underline either way, so it still reads as a link.

The named styles come from the theme's own file, under a `textStyles:` section, which is
optional:

```yaml
# themes/acme-corp/theme.yml
name: Acme Corp
textStyles:
  brand:
    color: accent1
    bold: true
  muted:
    color: lt2
```

**A style's name is a word, and a word does not care about case.** A theme that spells a
style `Brand` has it under `:brand[…]` and `:Brand[…]` alike, the way the directives
package folds the names of the directives themselves. The refusal for a name the theme does
not have spells the styles it does have the way the theme wrote them, because that is the
spelling the author has to change.

Ten mistakes in a theme's `textStyles:` section are refused when the theme is read rather
than reaching the slide:

| Refused | Why |
| --- | --- |
| a style that sets an attribute that does not exist | the attributes are a closed set |
| a style that sets nothing at all | a style that styles nothing is a mistake |
| a style that is not a mapping of attributes | a style carries one attribute per line |
| a style called `style` | that word is how the raw form is written |
| a style that sets a `highlight` | **not drawn by this half**, see below |
| a style that names another one in a different case | `Brand` and `brand` are one word |
| a colour that is not a colour | the message names every colour that would have been right |
| a size that is not a number of points | the message says what a size may be |
| a font that is not a name | a font is a family name |
| a flag that is not `true` or `false` | `yes` is a YAML truthy string rather than the flag |

Every one of them names what would have worked instead, so a mistake in a theme's
`textStyles:` section is never rendered as silence.

**When upgrading to `commonmark-generic-directives` 0.5**, check older decks for
bracketless names such as `:brand` or `:brand{bold}`. Version 0.4 treated them as
directives and could reject the deck. Version 0.5 prints them as ordinary text.
To style a word, include it in the brackets, as in `:brand[Corp]{bold}`.
An empty label such as `:brand[]` is invalid for a text style.

Both versions reject a style such as `:brand[Corp]` when the theme has no `brand`
style. The error lists the styles the theme provides.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

try {
    (new PresentationRenderer())->render(
        (new DeckParser())->parse("Acme :brand[Corp]\n"),
        sys_get_temp_dir() . '/deck.pptx',
    );
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
Slide 1 has the text style ":brand", which is not a style this theme has. The theme has no text styles; a theme names them in its "textStyles:" section.
```

**The label is parsed as inline Markdown.** `:brand[**Corp**]` is drawn as the word
`Corp` in the brand style and in bold: the label is Markdown, and the markup in it is
markup rather than characters. What CommonMark makes of a label is what the deck draws, so
a bare `*` or `_` is a character and not an intent — `2 * 3` and `snake_case` are drawn as
they are — and so is a construct CommonMark does not call emphasis: `__ Corp__` and
`** text**` are text, because a delimiter that opens an emphasis may not be followed by a
space and one that closes it may not be preceded by one.

**The two halves ask the same parser.** The corpus of the labels a style may be given, and
of what the parser makes of each one, is `tests/fixtures/labels.txt`, and the test reads
every label in it and checks that the deck draws what the parser reads — so the halves
agree with each other because they ask the same parser rather than because they keep the
same rules.

**A label holds no brackets.** It ends at the first `]`, so a link cannot be in one — a link
is written in brackets. `:brand[[Corp](https://example.com)]` is not a link with a styled
word in it: the directive ends at `:brand` and the rest is ordinary Markdown. A link *around*
the directive is the way to write one: `[:brand[Corp]](https://example.com)`.

**`highlight` is not drawn by this half.** PHPPresentation's font has no setter for one,
so a highlight would be an element of the run's own properties in the file — a pass over the
written package rather than a property of a run. Until there is one, the attribute is
refused by name rather than accepted and quietly dropped.

**Breaking**: a deck carrying an inline directive under a name that is not a style is one
this renderer now stops on. An unknown inline directive used to be drawn as its own source
text, which is the Word half's behaviour and the opposite of this one's.

### When a slide is too full

A block taller than the room left for it is clamped — drawn as small as the room allows —
rather than drawn over whatever is under it. That is the only safe thing to do, but it means
the file says nothing about what was lost, so the renderer says it:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$renderer = new PresentationRenderer();
$renderer->render(
    (new DeckParser())->parse("```\n" . str_repeat("line;\n", 60) . "```\n"),
    sys_get_temp_dir() . '/deck.pptx',
);

foreach ($renderer->overflows() as $overflow) {
    printf(
        "slide %d step %d %s: %s wants %dpx, %dpx left\n",
        $overflow['slide'],
        $overflow['step'],
        // A shape the deck placed itself is in no column, and `null + 1` would say column 1.
        $overflow['column'] === null
            ? sprintf('placed "%s"', $overflow['block'])
            : sprintf('column %d', $overflow['column'] + 1),
        $overflow['block'],
        $overflow['wanted'],
        $overflow['available'],
    );
}
```

```text
slide 1 step 1 column 1: code wants 1150px, 396px left
```

One entry per shape that had to be clamped, so a slide whose contents are taller than its
box reports every shape below the point it ran out. A run of paragraphs and lists is one
shape, so it is one entry where there used to be one per block. A [free shape](#free-shapes)
is in no column at all, so its entry carries `null` rather than a number in front of nothing.
The list is emptied by each `render()`: a layout belongs to one deck, so a caller converting
several in a loop reads the last one's.

A caller that would rather have no file than a file with a slide on it that is missing
something asks for the strict renderer, and gets `ContentOverflow` naming the slide, the
step, the column and the block:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\ContentOverflow;
use MarkdownPresentation\Render\PresentationRenderer;

try {
    (new PresentationRenderer(strict: true))->render(
        (new DeckParser())->parse("```\n" . str_repeat("line;\n", 60) . "```\n"),
        sys_get_temp_dir() . '/deck.pptx',
    );
} catch (ContentOverflow $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
Slide 1, step 1, column 1: its code needs 1150px of height and 396px are left. Shorten it, put it on a slide of its own, or render without the strict check to have it clamped.
```

### Layouts

A deck writes `layout: two-column`, never `layout: "Two Content"`. The theme maps the
portable role onto whatever its own template calls that layout, and the renderer builds one
slide layout part per role the deck used, carrying the theme's name for it:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$deck = (new DeckParser())->parse("---\nlayout: two-column\n---\n\n# Both\n\nLeft.\n\n::column\n\n## Right\n\nRight side.\n");
$path = sys_get_temp_dir() . '/deck.pptx';
(new PresentationRenderer())->render($deck, $path);

$zip = new ZipArchive();
$zip->open($path);
preg_match('#<p:cSld name="([^"]*)"#', $zip->getFromName('ppt/slideLayouts/slideLayout1.xml'), $m);
echo $m[1], "\n";

$slide = $zip->getFromName('ppt/slides/slide1.xml');
preg_match_all('#name="([a-z]+)"#', $slide, $names);
echo implode(' ', array_slice($names[1], 1)), "\n";
```

```text
Two Content
text text
```

`::column` on a line of its own moves everything below it into the next column. It is
the only way there is: a `##` is an ordinary heading and stays in whichever column it is
written, so the heading in the example above is drawn in the right one because the marker is
above it and not because of anything about the heading. There is no argument and no way
backwards — the marker means "the next column", which is the one direction a block can move
in. `::column=2` is a failure under `UnknownMarker` naming the marker that would have
worked, rather than a paragraph reading `::column=2` drawn on the slide. A marker written
inside a `:::click` region moves what follows the closing `:::` as well: a column is where a
block is drawn and a region is when it appears, so a region governs what a click reveals and
not where the text sits.

A deck that never writes one fills the first column and leaves the rest empty, which is
honest: it asked for a layout with columns and wrote one of them.

The two `text` shapes are the paragraphs either side of the marker, one shape each — see
[What a slide becomes](#what-a-slide-becomes).

A marker the layout cannot offer — one on a `content` slide, a third on a two-column one, or
either of those at the end of a slide with nothing written after it — is a failure naming the
role and how many columns it has, because the slide is what is missing them rather than the
marker. It is the markers that are counted rather than the blocks they left behind, so what a
deck's last line happens to be does not decide whether it renders:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

try {
    (new PresentationRenderer())->render(
        (new DeckParser())->parse("# One\n\nLeft.\n\n::column\n\nRight.\n"),
        sys_get_temp_dir() . '/deck.pptx',
    );
} catch (Exception $failure) {
    echo get_class($failure), ": ", $failure->getMessage(), "\n";
}
```

```text
MarkdownPresentation\Exception\UnsupportedColumn: Slide 1 has a "::column", and the "content" layout has 1 column. "::column" moves the blocks after it into the next column, so a slide that uses one needs a layout with more columns than this.
```

The eight roles are `title`, `content`, `two-column`, `section`, `blank`, `image-text`,
`image-title` and `image-slide`. Only the ones a deck uses are built, so a theme that maps two
of them does not fail on the six nobody asked for.

`blank` has no title box — that is what makes it blank — so a slide using it carries its title
as a heading: the one in its body if it wrote one, and the one its frontmatter named if it did
not. `level:` governs whichever of the two it is, at the same depth it would govern a body
heading. The alternative, refusing a `title:` on a blank slide, would refuse a perfectly good
deck over the one thing the library does draw perfectly well there.

The three picture layouts are roles in exactly that sense — a theme maps each to a layout name,
a template can supply the boxes for each, and *Reset* restores them:

| Role | What it is for | Columns | Title box |
| --- | --- | --- | --- |
| `image-text` | A picture beside a block of text | Two, the picture in the wider one | Yes |
| `image-title` | A large picture under a headline | One | Yes |
| `image-slide` | The picture alone, full bleed | One, the whole page | No |

`image-text` divides at a `::column` exactly as `two-column` does, so the picture — everything
above the marker — is the left column. Its two columns are separated by the same gutter a
bullet is from its text, not by a gap of its own, and the text column is wider than a picture's
share of the page would suggest: `ShapeWriter` estimates wrapping from the advance widths of
the face the theme draws the text in, and a column narrow enough to need that estimate to be
exactly right is a column where two paragraphs are drawn on top of one another.

`image-title` gives its headline a band one line tall rather than the two a content slide's
title box is given room for, because every pixel of that band is a pixel of picture.

`image-slide` has no title box and no margin either: its body box is the whole page, so the
picture is fitted to the page rather than to a box inside it. A title named on one is drawn as
a heading in the body, which is `blank`'s answer for the same reason.

```php
use MarkdownPresentation\Render\SlideGeometry;
use MarkdownPresentation\Theme\LayoutRole;

$geometry = new SlideGeometry();
[$picture, $text] = $geometry->body(LayoutRole::ImageText);

printf(
    "%dpx picture, %dpx text, %dpx apart\n",
    $picture->width,
    $text->width,
    $text->x - $picture->x - $picture->width,
);
```

```text
477px picture, 383px text, 20px apart
```

### Placeholders

A layout part is not only a name. Each one carries a placeholder for its title and one for
each of its columns, and the title shape on every slide refers to the layout's:

```xml
<p:sp><p:nvSpPr>
  <p:cNvPr id="2" name="Title Placeholder 2"/>
  <p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr>
  <p:nvPr><p:ph type="title"/></p:nvPr>
</p:nvSpPr>…</p:sp>
```

That is what makes *Reset Slide* restore anything, what puts the deck's titles in the outline
view, and what makes a layout other than a blank rectangle in the layout picker. The boxes a
layout's placeholders are written at are the boxes the slides are drawn in, so *Reset*
restores the geometry the slide already had and moves nothing.

`two-column` and `image-text` get two body placeholders, `idx="1"` and `idx="2"`; every other
role gets one. `blank` and `image-slide` get no title placeholder, because neither has a title
box — that is what makes `blank` blank and what makes `image-slide` the picture alone.

A slide's body is a stack of differently shaped blocks — a table, a picture, a code block, and
the frames of text among them — and none of them is a placeholder: promoting one would make
*Reset* move that shape and leave the rest of the column floating. A frame of text is the one
that would be expected to be a placeholder, holding the whole of a slide's body, and it is the
one that must not be: a slide *Reset* tidies is a slide whose body has moved. The outline view
shows a deck's titles and still shows no bullets.

### Templates

A theme may ship a `template.pptx` beside its `theme.yml`, and a deck written against it is
laid out in *that template's* geometry rather than in this library's. The template is read for
the placeholder boxes its own layouts carry, and both the slides and the layout parts this
renderer writes are placed at them:

```php
use MarkdownPresentation\Render\TemplateGeometry;

// The one theme in this repository that ships a template; see its theme.yml.
$boxes = (new TemplateGeometry((string) getenv('MARKDOWN_PRESENTATION_ROOT') . '/tests/fixtures/themes/templated/template.pptx'))->boxes();

printf(
    "%s: %d×%d at %d,%d\n",
    'Title and Content',
    $boxes['Title and Content']['title']->width,
    $boxes['Title and Content']['title']->height,
    $boxes['Title and Content']['title']->x,
    $boxes['Title and Content']['title']->y,
);
```

```text
Title and Content: 828×79 at 66,54
```

Those numbers are pixels of the 960 × 540 slide this library writes, and they come from a
template whose own page is 12192000 × 6858000 EMU — a stock 16:9 PowerPoint slide, 1280 × 720
of the pixels a box counts in. Each axis is scaled by the ratio of the template's page to this
one, so a placeholder keeps the position its designer chose rather than being divided by a
constant that only fits this library's own page. A deck on A4 rather than 16:9 works for the
same reason.

Three rules decide what a template is allowed to change:

- **A template fills in the roles it covers and says nothing about the rest.** A layout it
  does not have, and a layout it has with no placeholders in it — Office's own *Blank* — leave
  that role where `SlideGeometry` puts it. A theme's `layouts:` section is the other rule
  entirely: it is the whole mapping, so a role the section does not name is a role the theme
  does not map.
- **A template places; it does not typeset.** Sizes and alignments stay with `SlideGeometry`,
  because a template states them in a *master*'s `p:txStyles` — a whole typographic system,
  not a layout — and adopting one would resize the type of every deck that shipped a template.
- **A template supplies geometry, not decoration.** Its master's drawings — a logo, a rule, a
  decorated background — are not copied onto slides, because a deck's page is painted from
  `theme.yml` and the same artwork on two themes that disagree about it is worse than none.

A placeholder a layout states no position for takes its master's, which is what PowerPoint
writes for a layout that does not move the one it inherited. A footer, a date and a slide
number are placeholders too and are left out rather than laid out as body text.

A template that cannot be read is a named failure — `Exception\MalformedTemplate` — rather
than a theme that quietly renders as though it had not said where its geometry comes from. A
part of it that inflates past four megabytes is refused the same way, and the size is what the
part really holds rather than what the archive says it is.

#### Using your own deck as the template

Any deck will do — it does not have to be a `.potx` or come from PowerPoint's gallery. Copy it
into the theme directory as `template.pptx`, next to the `theme.yml` that names which of its
layouts each role gets. The deck this library was tested against is carried in the repository,
authored and saved by PowerPoint itself, so this is a real file rather than a description of
one:

```php
use MarkdownPresentation\Render\TemplateGeometry;

// A real deck: PowerPoint's own Facet design, with the palette and fonts changed.
$deck = (string) getenv('MARKDOWN_PRESENTATION_ROOT') . '/tests/fixtures/powerpoint/harbour-lights.pptx';
$boxes = (new TemplateGeometry($deck))->boxes();

foreach (['Title Slide', 'Title and Content', 'Two Content', 'Picture with Caption'] as $name) {
    $title = $boxes[$name]['title'];

    printf(
        "%-20s title %3d,%3d %3dx%3d   body %3d,%3d %3dx%3d\n",
        $name,
        $title->x, $title->y, $title->width, $title->height,
        $boxes[$name]['body'][0]->x, $boxes[$name]['body'][0]->y,
        $boxes[$name]['body'][0]->width, $boxes[$name]['body'][0]->height,
    );
}
```

```text
Title Slide          title 119,189 612x130   body 119,319 612x 86
Title and Content    title  53, 48 677x104   body  53,170 677x306
Two Content          title  53, 48 677x104   body  53,170 329x306
Picture with Caption title  53,378 677x 45   body  53, 48 677x303
```

That is the whole mechanism: each layout's placeholders, scaled onto the page this library
writes. *Two Content* has two columns, so a `two-column` slide gets two; *Picture with Caption*
numbers its picture placeholder `idx="1"` and its caption `idx="2"`, so the picture goes in the
first column and the caption under it.

The number of placeholders is also the number of columns a role has, whatever the role is
called: map `content` onto *Two Content* and a `::column` on a content slide splits it, because
that is how many boxes the layout has.

So the theme directory is the template plus the one file that names it:

```
themes/harbour/
├── theme.yml          name: Harbour, and which of your deck's layouts each role gets
└── template.pptx      your deck, copied in
```

```yaml
# The `layouts:` section of the theme's own file. The layout names are your deck's,
# verbatim — check them in PowerPoint's slide master view. A role the section does not
# name is a role the theme does not map, and a deck that asks for one is told so; a
# layout your template does not have leaves the role where this library puts it.
layouts:
  title: Title Slide
  content: Title and Content
  two-column: Two Content
  section: Section Header
  image-title: Picture with Caption
```

Copy those names from the slide master view rather than the ribbon: they are usually the same
and are not guaranteed to be, and a deck saved on a German installation writes
`Titel und Inhalt` for the layout this one calls `Title and Content`.

Two things about reading a template go wrong often enough to be worth saying, and both were hit
while building the fixtures above. **The page is scaled, not divided**, which is why A4 works at
all. And **a placeholder written `<p:ph idx="1"/>` is a body**: PowerPoint leaves the `type` out
where the schema's default applies, and `idx` alone is what identifies it, so a reader that
matches `type` as written inherits nothing from the master and *Title and Content* silently
loses its body box.

### Free shapes

Everything so far is laid out for you. A **free shape** is one you place yourself, in pixels or
in fractions of the slide, and it is written in the body of a slide with the same two-colon
directives the step markers use. **Its attributes are separated by a space**:

```markdown
---
layout: blank
---

::rectangle{fill=panel layer=back}

::circle{left=8% top=10% width=6% height=6% fill=accent1}

:::content{left=20% top=40% width=60% height=40% fill=none font-size=20}
## Q3 review
- 4,182 signups
:::
```

A comma is not a separator: a value runs to the next space, so `width=40%, height=20%` is one
value of `40%,` and one attribute nobody reads. A failure about such a value says so, rather
than leaving the author to change a number that was right.

A closed set of names is drawn, and nothing else — a name outside it is a failure that lists
them all, so the vocabulary is in the error rather than in a place you have to find:

| Directive | Draws |
| --- | --- |
| `::rectangle` | a rectangle |
| `::roundrect` | a rounded one, with `border-radius` |
| `::ellipse` | an ellipse |
| `::circle` | an ellipse that is as wide as it is tall |
| `::triangle` | an isosceles triangle |
| `::diamond` | a diamond |
| `::chevron` | a chevron |
| `::hexagon` | a hexagon |
| `::arrow` | a right-pointing arrow |
| `::line` | a hairline rule as thick as its `stroke-width` |
| `::image` | a picture |
| `::slide-number` | the number of the slide, and with `of=true` the number of the deck after it |
| `:::content` … `:::` | Markdown, in a box you sized |

`layout: blank` is what most of these want: a slide whose whole content is free shapes has no
title to place them around. They work on any role, and a shape is written over or under the
role's own shapes according to its `layer`.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$deck = (new DeckParser())->parse(
    "---\nlayout: blank\n---\n\n::rectangle{left=0 top=0 width=100% height=100% fill=panel layer=back}\n"
    . "::circle{left=50% top=50% width=10% height=10% fill=accent1 anchor=center}\n"
    . ":::content{left=8% top=40% width=40% height=20% font-size=18}\nWords.\n:::\n",
);
$path = sys_get_temp_dir() . '/deck.pptx';
(new PresentationRenderer())->render($deck, $path);

$zip = new ZipArchive();
$zip->open($path);
$slide = $zip->getFromName('ppt/slides/slide1.xml');
// The shape tree itself is the first name and carries none, so it is left out.
preg_match_all('#<p:cNvPr id="\d+" name="([^"]*)"#', $slide, $names);
echo implode(' ', array_filter($names[1])), "\n";

// 9525 EMU is the pixel PHPPresentation converts at.
preg_match('#name="circle".*?<a:off x="(\d+)" y="(\d+)"#s', $slide, $circle);
printf("%d,%d\n", intdiv($circle[1], 9525), intdiv($circle[2], 9525));
```

```text
rectangle circle content
453,243
```

`rectangle` is written first because it is `layer=back`; `content` and `circle` are written
after the layout's own shapes, so they are drawn over them. A later shape in `p:spTree` is the
one on top, which is the whole of what `layer` means and the reason a panel behind a slide's
text has to be written before the text.

#### Placement

Eight attributes, on every name:

| Attribute | Default | |
| --- | --- | --- |
| `left`, `top` | `0` | where the box starts |
| `width`, `height` | `100%` | its size, so a shape with no attributes is full bleed |
| `anchor` | `nw` | which corner `left` and `top` name: `nw` `n` `ne` `e` `se` `s` `sw` `w` `center` |
| `layer` | `front` | `back` writes the shape before the layout's own, `front` after |
| `rotate` | `0` | degrees clockwise, about the middle of the box: `45`, `-30`, `45deg` |
| `bleed` | `false` | whether the shape may run off the edge of the slide |

`anchor` is what makes a percentage usable for centring, which is the thing a model reaches for
most often. `left=50% top=50% anchor=center` puts the box's **middle** at the middle of the
slide rather than its corner:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\CommonMark\BlockTranslator;
use MarkdownPresentation\Filesystem\PathScope;
use MarkdownPresentation\Theme\Theme;

$blocks = (new BlockTranslator())->parse(
    "::rectangle{left=50% top=50% width=20% height=20% anchor=center}\n",
    1,
    '.',
    new PathScope(['.']),
    Theme::defaults(),
);

foreach ($blocks->shapes() as $shape) {
    $box = $shape->placement->box;
    printf("%d,%d %dx%d\n", $box->x, $box->y, $box->width, $box->height);
}
```

```text
384,216 192x108
```

A box lies **within** the slide. One that does not is refused with the numbers rather than
clamped, because a shape quietly drawn somewhere other than where it was asked for is a deck
that renders and shows something the author did not write — and nothing in the file says so.
Full bleed is still reachable, because `left=0 width=100%` is exactly the edge.

That is a claim about the **box**, and `rotate` is what makes it worth saying so: a square
turned forty-five degrees keeps its hundred-pixel box and reaches past the edge of it. What
is checked is what the deck placed; the tilt is the author's.

### Bleeding off the edge

A shape that runs off the edge of the slide is a thing a deck may want: the eight grey
circles behind a title are meant to be cut off by the page, and a shape that cannot be
written that way has to be a picture of one.

`bleed=true` on the shape is the permission:

```markdown
::ellipse{left=-8% top=62% width=22% height=34% fill=panel bleed=true}
```

A shape that bleeds may have a negative `left` or `top`, and may be wider than the slide
reaches. It still has to be **on** the slide: a shape whose whole box is past an edge is a
shape nobody will ever see, and `bleed=true` does not make it visible.

The permission is on the shape rather than on the deck, because the refusal it replaces is on
the shape too. A deck-level switch would silence the check for every shape in it, including
the ones nobody thought about, and a `left=-20` that was a typo is exactly what the check is
for.

### Turning a shape

`rotate` turns a shape about the **middle of its own box**. The box does not move and does not
resize, so a rotated shape is still the box you placed — which is also how a label is turned
*with* the arrow it sits on:

```markdown
::arrow{left=5% top=34% width=32% height=15% fill=accent1 rotate=-12}

:::content{left=5% top=38% width=32% height=7% rotate=-12 align=center vertical-align=middle font-size=16}
**Retention** 94%
:::
```

A `:::content` box is a shape, so it carries `rotate` like the other eleven — which is how a
label is turned with the arrow it sits on. The other way to put words on a shape, the shape's
own `label`, turns with it for free; both are under
[Text inside a shape](#text-inside-a-shape).

Three rules, each for a reason:

| | |
| --- | --- |
| **Whole degrees only** | `a:xfrm rot` is in sixtieths of a degree and the setter is an `int`, so `22.5` is a `TypeError` rather than a rounded angle. It is refused with the spelling that works. |
| **Negative and past a turn are fine** | `rotate=-12` is a counter-clockwise tilt and `rotate=400` is a turn and a bit. Both are wrapped to a single turn rather than refused, which is what PowerPoint does when it reads one. |
| **A full turn is no turn** | `rotate=360` and `rotate=0` write no `rot` at all, rather than `rot="0"` or `rot="21600000"`. |

Rotation is invisible on `::circle` and `::ellipse` — an ellipse turned ninety degrees looks
exactly like an ellipse. It shows where a shape has a corner to be different at.

#### Measurements

Two readings of a bare number, and the difference is what each is written in everywhere else
here: **a position or a size on the slide is pixels**, and **a size of type or of line is
points**. Both spellings are accepted anywhere, and a percentage only where there is an axis to
resolve it against.

| Written | Means |
| --- | --- |
| `320`, `320px` | 320 pixels |
| `40%` | 40% of 960 across, or of 540 down |
| `2pt` | two points — 2⅔ pixels |
| `left=320` | 320px, the first reading |
| `font-size=24` | 24pt, the second |

A circle's **two percentages resolve against the height**, which is the one decision here that
is not a rule. `width=10% height=10%` is the square the author wrote, and resolved against their
own axes the two would be 96 by 54 — an ellipse that reads as a mistake rather than as a
circle. One axis makes the spelling mean what it says, and it makes the defaults work: a circle
with no size at all is the biggest one the slide's height allows rather than one 420px too wide.

A circle with one size takes it for both. With two that differ it is refused, because squaring
it silently would draw something other than the box the deck wrote:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

foreach (["::circle{width=120}\n", "::circle{width=120 height=80}\n"] as $slide) {
    try {
        (new PresentationRenderer())->render((new DeckParser())->parse($slide), sys_get_temp_dir() . '/deck.pptx');
    } catch (Exception $failure) {
        echo $failure->getMessage(), "\n\n";
    }
}
```

```text
Slide 1 gives a "::circle" a width of 120 and a height of 80. A circle is as wide as it is tall; give one size or the other.

```

#### Colour

A colour is `none` or `transparent`, one of the four names a shape *plays*, one of the twelve
theme *slots* under either of their two spellings, or a hex value:

| Written | Means |
| --- | --- |
| `none` `transparent` | nothing — written `a:noFill`, not inherited |
| `page` `ink` `subtle` `panel` | what the page behind the slide, the body text, a quote and a code block's panel are each drawn in |
| `accent1`–`accent6`, `dk1` `lt1` `dk2` `lt2`, `hlink` `folHlink` | the theme's own slots |
| `dark1` `light1` `dark2` `light2` `hyperlink` `followedHyperlink` | the same slots, under the names an earlier draft of the concept used |
| `#4C1D95` | that hex, with or without the `#` |

The four role names come first because they are what the rest of the library paints with: a
free shape and a laid-out one are the same colour on the same theme. A deck written in them
survives a theme swap and one written in hex does not.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\CommonMark\BlockTranslator;
use MarkdownPresentation\Filesystem\PathScope;
use MarkdownPresentation\Theme\ThemeResolver;

$blocks = (new BlockTranslator())->parse(
    "::rectangle{fill=panel stroke=accent1}\n",
    1,
    '.',
    new PathScope(['.']),
    (new ThemeResolver())->resolve('default')->theme(),
);

foreach ($blocks->shapes() as $shape) {
    printf("%s on %s\n", $shape->paint->fill?->getRGB(), $shape->paint->stroke?->getRGB());
}
```

```text
E7E6E6 on 4472C4
```

An unrecognised name is refused, never quietly black.

#### A gradient

A shape may be painted with a gradient instead of a colour, and the gradient is written as
its stops:

```markdown
::rectangle{gradient="accent1,dk1@50,lt2" gradient-angle=45}

::circle{gradient="accent2,accent1" gradient-radial}
```

| Attribute | |
| --- | --- |
| `gradient` | the stops, one after another with a comma between them |
| `gradient-angle` | the angle in degrees; 180° is top to bottom |
| `gradient-radial` | the gradient runs from the middle of the shape outwards |

A stop is a colour in the [vocabulary above](#colour), and it may carry the position it is
at as a percentage of the gradient: `accent1@50` is that stop at half of the way. A stop
that carries none is spread evenly among the ones that do, and a gradient of fewer than two
stops is refused — the format asks for two at the very least.

The stops have to move forward. Two stops at the same place are refused, because a gradient
whose stops do not move forward is one the reader cannot draw.

**There is a ceiling on a gradient**: at most **100 stops**, and at most **8192 characters**
of them. A hundred stops is already more than a picture can show, and the stops are read
apart before they are counted, so the length is the bound and the count is the second one.

The angle is CSS's: **0° is to the top, 90° to the right, 180° to the bottom**. A radial
gradient runs from the middle outwards and has no angle, so `gradient-angle` with
`gradient-radial` is refused.

A shape is filled with a colour **or** with a gradient, and `fill` together with `gradient`
is refused rather than one of them being dropped.

#### The rest of the attributes

| Attribute | On | |
| --- | --- | --- |
| `fill`, `stroke` | the ten ink shapes, `::content`, `::slide-number` | |
| `gradient`, `gradient-angle`, `gradient-radial` | the ten ink shapes, `::content`, `::slide-number` | see [A gradient](#a-gradient) |
| `alpha` | the ten ink shapes, `::content`, `::slide-number` | 0–100 for the whole shape; one percentage, written on every colour it has |
| `stroke-width` | the ten ink shapes, `::content`, `::slide-number` | in points; `0` is a hairline |
| `border-radius` | `::roundrect` only | in pixels |
| `label` | the ten ink shapes | the shape's own text — see [Text inside a shape](#text-inside-a-shape) |
| `src`, `alt`, `fit` | `::image` | |
| `mask` | `::image` only | the shape the picture is drawn in — see [A picture in a shape](#a-picture-in-a-shape) |
| `color`, `font-size`, `font-family`, `align`, `vertical-align`, `padding` | `::content`, `::slide-number` | |
| `of` | `::slide-number` only | the number of the deck after the number of the slide |
| `shadow-color`, `shadow-distance`, `shadow-blur`, `shadow-direction`, `shadow-alpha` | all thirteen | see [A shadow](#a-shadow) |

`fit` is `contain` (keep the ratio, fit inside, centred) or `stretch` (take the box exactly).
`fit=cover` is refused by name: it is a crop rather than a fit, PHPPresentation writes a picture
either proportional or stretched, and there is nowhere to put the crop rectangle — so it would
be drawn as `contain` and left to be noticed.

#### A placed text block

`:::content` is Markdown between its fences, drawn as **one** box:

```markdown
:::content{left=8% top=60% width=40% height=30% fill=none color=ink font-size=18 align=left}
## Q3 review
- Shipped the **new** pricing page
- 4,182 signups
:::
```

It holds paragraphs, headings, lists and quotes — the blocks a text frame holds anywhere else.
A table, a code block, a picture and a rule are each a shape of their own, and each is refused
by name rather than drawn, because a shape's id in the file is its position in the slide's
shape collection and the renderer counts them rather than looking them up. A `::click` or a
`::column` inside one is refused too: it is one box on one step.

Text that does not fit is clamped to the box and reported by
`overflows()` like any other block, with no column behind the entry — there is no column, and
putting `0` there would be a number in front of nothing.

**There is no `text` attribute on a shape, and `:::content` is why.** A shape with text in it
is expressible today, and it is the composable version: draw the shape, then put a
`:::content` box over it and give both the same `rotate`. What a `text` attribute would add is
a *second* way to put words on a slide, and it would be the worse one — see
[Text inside a shape](#text-inside-a-shape).

#### Text inside a shape

There are **two** ways, and the choice is one object against styled text.

`label` is the shape's own text, in the shape's own body:

```markdown
::arrow{left=6% top=20% width=34% height=13% fill=accent1 label="Retention 94%" rotate=-6}
```

That is **one shape in the file**, and it is the native thing: double-click the arrow in
PowerPoint and the cursor is in the arrow, and dragging the arrow drags the words with it. It
also turns with the shape without a second `rotate` to keep in step.

What it costs, and it is a real cost:

| | |
| --- | --- |
| **No Markdown** | one plain run, so `**bold**` is six literal asterisks |
| **No type control** | PHPPresentation writes `<a:r><a:t>…</a:t></a:r>` with **no `a:rPr`** — no size, no face, no colour, and no attribute here that reaches one |
| **Centred, both ways** | `algn="ctr"` and `anchor="ctr"` are written into the element rather than read from anything |
| **One ink** | `tx1`, the theme's body text colour. It follows `dark:`, so a label is legible on a filled shape in either theme — what it has no contrast against is the shape's *own fill* where that is close to the page's, and a pale fill on a dark theme is the case that washes out |
| **Centred in the box** | not in the shape's visual mass, so on an asymmetric one — `::arrow` above all — the words read as pushed towards the tail |

`:::content` over the shape is the other way, and it is what the label is for when any of that
matters — Markdown, `**bold**`, a [link](#links), `color`, `font-size`, `font-family`, `align`,
`padding`, and a `rotate` to match:

```markdown
::arrow{left=6% top=20% width=34% height=13% fill=accent1 rotate=-6}

:::content{left=6% top=22% width=34% height=9% rotate=-6 align=center vertical-align=middle font-size=16}
**Retention** 94%
:::
```

**Two shapes in the file, not one.** That is the whole of the trade: `label` is one object you
can double-click and drag, with words you cannot style; `:::content` is words you can style, on
an object that does not move when the shape moves. PowerPoint edits them as two things, because
they are two things.

A `label` is refused on `::image`, which is a `p:pic` with no text body at all, on
`:::content`, whose body is already its text, and on `::slide-number`, whose text is the number
of the slide — putting the same words in the same place twice is the mistake all three
refusals are about.

#### A shadow

Five attributes, on all thirteen directives:

| Attribute | | |
| --- | --- | --- |
| `shadow-color` | one of the four role names, a theme slot, or hex | `ink` where the deck names none |
| `shadow-distance` | whole pixels, `0` to `1500` | `0` — an offset with no blur is a hard edge |
| `shadow-blur` | whole pixels, `0` to `1500` | `0` |
| `shadow-direction` | whole degrees, clockwise from the right | `90` — straight down |
| `shadow-alpha` | `0`–`100` | `100` |

```markdown
::hexagon{fill=lt2 shadow-distance=12 shadow-blur=6 shadow-direction=45 shadow-alpha=50}
```

**Distance and blur are pixels, not points.** A shadow is a size on the slide and the slide is
measured in pixels, which is the rule the rest of this page states for a position and a size.
PowerPoint's own UI offers shadow size in points, so this is a deliberate departure from it
rather than an oversight.

**Direction is degrees** and is wrapped the way `rotate` is: `shadow-direction=360` and
`shadow-direction=0` are the same, and `-90` is `270`. There is no x/y pair to place a shadow
with, so an angle is the only way to put one off-axis.

**One attribute is enough.** `shadow-blur=4` on its own is a shadow, and a shape that names none
of the five is written with no `<a:effectLst>` at all rather than with one that says the shape
has no shadow.

**`shadow-color=none` and `shadow-color=transparent` are refused**, even though `fill=none` and
`stroke=none` mean *do not draw this* and are honoured. A shadow has nowhere to record a colour
of its own — DrawingML draws an outer shadow as a coloured copy of the shape — so "no colour"
has no representation there, and answering it with a default would draw a fully opaque black
shadow for the word *transparent*. For no shadow at all, leave off every shadow attribute.

**A distance or a blur may reach 1500 pixels** — the slide's width plus its height. Beyond that
the value is refused by name rather than written: PHPPresentation converts pixels to EMU with a
**float** multiply, and PHP prints a large float as `9.525E+14`, which is not a number
`ST_PositiveCoordinate` can hold. PowerPoint reads one; a validator, Keynote or a server-side
renderer need not.

A shadow is on the shape, not on the words inside it: a `label` takes the shadow of the shape it
sits in, and a `:::content` block casts one from its own border. `::image` casts one too — a
`p:pic` carries an effect list of its own.

#### A panel over a picture

A shape painted with a colour and an alpha is seen through the page. `alpha` is one percentage
for the whole shape, written into the colour of the fill and of the stroke, so the shape is seen
slightly through the page rather than a fill and an outline that disagree about how solid they
are.

That is what gives words over a picture something to be read against. The picture, a panel over
it and the words over that are three shapes, and the order they are written in is the order they
are drawn in:

```markdown
::image{src="landscape.webp" left=0 top=0 width=100% height=100% fit=stretch layer=back}
::rectangle{left=0 top=0 width=100% height=100% fill=lt1 alpha=75 layer=back}
:::content{left=8% top=38% width=84% height=24% color=dk1}
Words on a panel.
:::
```

The library knows the colour of the panel and the colour of the words, and not what the
photograph is made of — so how readable the words are is a thing to look at rather than a thing
the library can promise.

**A box behind the words** is the same shape with an opaque fill, and only the words are on it:
the picture around the box keeps its own colours. `fill=lt1` alone would be opaque as well — a
colour without an alpha is whole — so `alpha=100` says it rather than leaving it to be read.

```markdown
::image{src="landscape.webp" left=0 top=0 width=100% height=100% fit=stretch layer=back}
:::content{left=7% top=28% width=58% height=34% fill=lt1 alpha=100 padding=16}
Words in a box.
:::
```

#### A picture in a shape

A picture is drawn in a rectangle, and a picture can be drawn in another shape instead. The shape
is the picture's own rather than a frame drawn around it: the file writes it as the geometry of
the picture, which is what PowerPoint writes for a picture cropped to a shape.

```markdown
::image{src="logo.png" mask=circle left=10% top=20% width=30% height=30% fit=contain}
```

The masks are `circle`, `ellipse`, `roundrect`, `triangle`, `diamond`, `hexagon`, `chevron`,
`arrow`, `star`, `heart`, `teardrop`, `cloud`, `moon`, `donut`, `frame` and `plaque` — and a name
outside them is refused with the list of what would have worked, the way every other name
outside a vocabulary is.

The mask is a shape and not a size: the picture keeps the box it was given, and the shape is
drawn in it. A `circle` and an `ellipse` are the same shape, and the picture's own proportions
decide which of the two it looks like.

#### What is refused, and how it reads

An attribute a directive does not read is refused rather than ignored, and that is the whole of
the design: an ignored attribute is the one mistake here that leaves no trace at all.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

$decks = [
    "::rect{a=1}\n",
    "::rectangle{left=900 width=120}\n",
    "::circle{width=120 height=80}\n",
    "::rectangle{fill=chartreuse}\n",
    "::rectangle{rotate=22.5}\n",
    "::image{src=\"chart.png\" fill=accent1}\n",
    "::rectangle{left=10%, top=20%}\n",
];

foreach ($decks as $slide) {
    try {
        (new PresentationRenderer())->render(
            (new DeckParser())->parse($slide),
            sys_get_temp_dir() . '/deck.pptx',
        );
    } catch (Exception $failure) {
        echo $failure->getMessage(), "\n\n";
    }
}
```

```text
Slide 1 opens the directive "::rect{a=1}", which is not something a slide draws. The free shapes are: arrow, chevron, circle, content, diamond, ellipse, hexagon, image, line, rectangle, roundrect, slide-number, triangle. Two colons mark a step as "::click" or a column as "::column" and three open a step region as ":::click"; a placed text block is ":::content" with its Markdown between the fences.

Slide 1 places "rectangle" at left 900px with a width of 120px, which reaches 1020px. A free shape lies within the 960px wide slide: write left=0 width=100% for one that reaches the edge — or write bleed=true if it is meant to run off it.

Slide 1 gives a "::circle" a width of 120 and a height of 80. A circle is as wide as it is tall; give one size or the other.

Slide 1 gives "rectangle" a fill of "chartreuse". A colour is either no colour at all (none or transparent), a role (page, ink, subtle, panel), a theme slot (dk1, lt1, dk2, lt2, accent1, accent2, accent3, accent4, accent5, accent6, hlink, folHlink), a name the concept draft used (dark1, light1, dark2, light2, hyperlink, followedHyperlink), or a hex value such as #4C1D95.

Slide 1 gives "rectangle" a rotate of "22.5". A rotation is a whole number of degrees, and turns the shape about the middle of its box: rotate=45, rotate=-30, rotate=45deg.

Slide 1 gives "image" an attribute "fill", which it does not read. The attributes are: alt, anchor, bleed, fit, height, layer, left, mask, rotate, shadow-alpha, shadow-blur, shadow-color, shadow-direction, shadow-distance, src, top, width.

Slide 1 gives "rectangle" a left of "10%,". Attributes are separated by a space, not a comma. A length is a number, a number of pixels, a number of points, or — for a position or a size — a percentage of the slide: left=40%, left=320, font-size=24pt.
```

Two things are **not** offered and are refused rather than approximated: a dashed outline,
because PHPPresentation writes an autoshape's stroke as one colour and one width; and a label
in brackets, because a free shape has nowhere to put one.

### Slide templates

The furniture of a deck — the wordmark, the rule, the page number — is the same on every
slide, and writing it out on every slide means changing it on every slide. A **template** is
that furniture written once: a slide of the deck's own Markdown that names a template, and
every slide that names it is drawn with it.

```markdown
---
template: brand
---
:::content{left=4.5% top=3.9% width=30% height=5% fill=none padding=0 color=FFFFFF font-size=11 font-family=Calibri align=left vertical-align=middle}
Acme
:::

::line{left=5% top=72.9% width=30% height=0.2% stroke=6D4BD1 stroke-width=1}
```

and every slide that wants that furniture says so:

```markdown
---
layout: blank
template: brand
---
```

A template's frontmatter names the template and nothing but its own settings, and that is
what tells a definition from a slide that draws one: a definition has no `layout:`, because
it is not drawn in one. A definition is **not a slide of the deck**. It is not drawn, it has no number,
and it does not count towards the number of slides — which is what makes one definition and
many slides add up to one slide each.

A definition may carry settings of its own, and they are **the template's**: every slide that
draws the template gets them. They are named as the template's, under `template-settings:`,
so that the ordinary keys mean the slide's own everywhere — a slide that draws a template and
names a `background:` of its own is a slide, and is drawn:

```markdown
---
template: brand
template-settings:
  background: accent1
  theme-variables:
    dark: true
---
```

```markdown
---
layout: blank
template: brand
background: accent2
---
```

The second slide draws the template and paints its own page over the template's.

The deck's own settings are named as the deck's, under `deck-settings:`, and every slide of
the deck is drawn with them — see [A slide's background, and its own
values](#a-slides-background-and-its-own-values).

A slide may name several templates, and the chrome of each of them is drawn on it:

```markdown
---
layout: blank
template: [brand, page-number]
---
```

`layout:` and `template:` are independent. `layout:` chooses the geometry — the role the
theme's `layouts:` section maps onto a box on the page — and `template:` adds furniture on top of
it. `layout: blank` with `template: brand` is therefore a slide with no furniture of its own
and the wordmark and the rule drawn where the template puts them.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$deck = (new DeckParser())->parse(
    "---\ntemplate: page\n---\n::slide-number{left=94% top=92% width=5% height=6%}\n\n"
    . "---\nlayout: blank\ntemplate: page\n---\n\n"
    . "---\nlayout: blank\ntemplate: page\n---\n",
);
$path = sys_get_temp_dir() . '/deck.pptx';
(new PresentationRenderer())->render($deck, $path);

$zip = new ZipArchive();
$zip->open($path);

for ($slide = 1; $slide <= 2; $slide++) {
    $xml = $zip->getFromName("ppt/slides/slide{$slide}.xml");
    preg_match('#<a:t>(?:<!\[CDATA\[)?(.*?)(?:\]\]>)?</a:t>#s', $xml, $number);
    echo $number[1], "\n";
}
```

```text
1
2
```

#### What a template may hold

Chrome, and nothing else: the free shapes — `::image`, `:::content`, `::line`,
`::slide-number` — and the words a `:::content` block carries. Ordinary Markdown in a
template is refused by name, because a template is drawn on every slide that names it and the
words of a slide written into one would be on every one of them.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

try {
    (new PresentationRenderer())->render(
        (new DeckParser())->parse("---\ntemplate: brand\n---\n# A heading\n"),
        sys_get_temp_dir() . '/deck.pptx',
    );
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
The template "brand" holds a heading. A template holds chrome, not content: the free shapes it draws, and the words a ":::content" block carries.
```

#### The page number

`::slide-number` is a shape like any other: it takes the same placement attributes and is in
the layer order with them. The renderer fills in the number of the slide it is drawn on, and
`of=true` writes the number of the deck after it.

```markdown
::slide-number{left=94% top=92% width=5% height=6% color=94A3B8 font-size=10 font-family=Calibri align=right vertical-align=middle}
```

"3 / 28" is the third slide of a deck of twenty-eight, and the twenty-eight is the number of
the slides: a template definition is not one of them.

The page number is furniture, so it is written in a template and drawn on every slide that
names it. A slide may write one itself as well, and the number it carries is the number of
the slide it is on.

#### The templates file

A deck may keep its templates in a file beside it and name it in the deck's frontmatter:

```markdown
---
theme: ./theme.yml
templates-file: ./templates.md
---
```

`templates.md` is a Markdown file of template definitions in the same syntax as a deck, and it
is resolved against the deck's own directory — so a deck and the furniture it shares travel
together. A file that is not there is a failure, and so is a file outside the directories the
render may read: a path a deck wrote is held to the same scope as a picture in it.

**The deck's own templates override the imported ones of the same name** — the same rule the
theme resolver applies by search order, and the reason a deck can change one word of a house
style without changing the house style.

### Steps

Two colons for a boundary, three for a region:

| Written | Means |
| --- | --- |
| `::click` | everything after it is the next step |
| `::click=3` | everything after it is step three |
| `:::click` … `:::` | everything between them is one step of its own |
| `::column` | everything after it is in the next column |
| `::note` … `::` | a speaker note, taken off the slide |

`::click` and `::column` share two colons and neither is a prefix of the other, so a step
marker is a step marker and a column marker is a column marker; the suite asks both directions
rather than reasoning about them. `::column` moves no step, which is why a build-up written
across two columns spends the same clicks it would on one column. Every marker in the table is
recognised in either case, so `::Click`, `::Column`, `:::Click` and `::Note` are the markers they
look like: a deck written by a model capitalises a directive as readily as it writes it in lower
case, and a marker drawn on the slide is one its author thought they had read.

A step is a click in a build-up on **one** slide. Every block of the slide is written onto it
at once, and the steps a reader clicks through are written as a PowerPoint animation that
reveals the shapes belonging to each one:

```markdown
Always visible from the first step.

::click

The second thing, on the next click.

::click

The third thing, on the click after that.
```

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$deck = (new DeckParser())->parse(
    "# One\n\nFirst.\n\n::click\n\nSecond.\n\n::click\n\nThird.\n",
);
$path = sys_get_temp_dir() . '/deck.pptx';
(new PresentationRenderer())->render($deck, $path);

$zip = new ZipArchive();
$zip->open($path);

$parts = [];

for ($i = 0; $i < $zip->numFiles; $i++) {
    $parts[] = $zip->getNameIndex($i);
}

echo count(preg_grep('#^ppt/slides/slide\d+\.xml$#', $parts)), " slides\n";

$slide = $zip->getFromName('ppt/slides/slide1.xml');

preg_match_all('#name="([a-z]+)"#', $slide, $names);
echo 'shapes: ', implode(' ', $names[1]), "\n";

// Every effect written with `nodeType="clickEffect"` opens a click; the `withEffect`s after it
// join that one. Both name the shape they reveal in `<p:spTgt spid="…">`.
preg_match_all(
    '#nodeType="(clickEffect|withEffect)">(?:(?!nodeType=).)*?spid="(\d+)"#s',
    $slide,
    $effects,
    PREG_SET_ORDER,
);

foreach ($effects as $effect) {
    echo $effect[1] === 'clickEffect' ? "click reveals {$effect[2]}\n" : "  and {$effect[2]}\n";
}
```

```text
1 slides
shapes: title text text text
click reveals 4
click reveals 5
```

The first step is not a click: it is on the slide before the reader clicks anything, and so is
the title, which is written once and never changes. A `::click=3` with nothing written on step
two costs no click either, because a click that reveals nothing is a click the reader spends
to see no change.

A step with more than one shape opens one click and joins the rest to it with `withEffect`,
which is the whole of the difference between a step and one click per shape:

`::click=3` names step three outright, and a region opener takes the same argument:

```markdown
::click

The second thing.

::click

:::click

The third thing, written as a region.

:::
```

A region is the boundary and its fences in one: everything between them is read at the step its
opener names, through the same counter a bare marker moves, so a build-up can be written as the
parts it is made of. A `:::` with nothing to close, and a `::note` with nothing to close it, are
failures naming the spelling that would have worked. A region keeps its own steps: the text after
the closing `:::` goes back to the step the region opened at rather than to the last step inside
it. Of the two markers, only `::column` carries past the closer.

A step number that does not go forwards, a `::click=` with nothing after the equals, and a step
that is not a number are all failures, and so is a `::column` carrying an argument: the marker
takes none. So is a marker at the end of a list item: honouring one would mean splitting a
single list block into several, which is a different feature from the one claimed here, so the
refusal names the mistake instead of drawing the marker on the slide.

### How many steps a deck may have

Two ceilings, and they no longer bound one thing between them:

| Ceiling | Value | Bounds |
| --- | --- | --- |
| `Render\CommonMark\BlockTranslator::MAX_STEP` | 500 | the steps one slide may build up in |
| `Render\PresentationRenderer::MAX_SLIDES` | 1000 | the slides one deck may write |

Both are refused by name, with the number that would have worked in the message. `MAX_STEP` is
what a deck is allowed to *say*: a step number is a position in a chain somebody clicks through,
and a position in the billions is a deck written by something that did not mean it — which is
also why a twenty-digit number, which saturates the cast to `PHP_INT_MAX` on the way, is refused
rather than trusted. `MAX_SLIDES` is the deck's own slide count, refused before the first slide
is built.

Neither costs what it used to. A step is no longer a `.pptx` part of its own with its shapes,
its rels and its entry in `[Content_Types].xml`, so a deck of forty slides with twenty steps
each writes forty slides rather than eight hundred, and the 500 steps that one slide may name
cost the renderer nothing at all. The numbers are the same because they were chosen for how long
a build-up a person writes, not for how long one takes — a build-up of 500 clicks is not a slide
anybody gives, and a talk of 1000 slides does not exist.

### The ceilings of the furniture

The furniture of a deck is bounded too, because the chrome of a template is drawn on every
slide that names it:

| Ceiling | Value | Bounds |
| --- | --- | --- |
| `Render\Furniture::MAX_SHAPES` | 100 | the shapes one slide may carry, the chrome of a template included |
| `Template\TemplatesFile::MAX_BYTES` | one megabyte | the templates file a deck may name in its frontmatter |

Both are refused with the number and the ceiling in the message, and the shape count is the
other half of the slide count: a hundred shapes on a slide is a hundred shapes on each of the
slides that draw them.

### Images

A relative image path resolves against the directory the renderer was given, which is the
first constructor argument. A path that is not a file is a failure naming where it looked,
because PowerPoint embeds what is on disk and a missing image is a shape with no picture in
it and no complaint from anywhere.

**A path has to land inside that directory.** The path is resolved with `realpath()` and the
result has to be under a directory the caller allowed, and the renderer's own directory is
the first of them. The other two ways out — `../` and a symlink — are exactly the two a
prefix test on the written path cannot see, which is why it is the resolved path that is
tested:

| Deck writes | Before | After |
| --- | --- | --- |
| `![](/etc/hosts)` | `ppt/media/hosts1` holding the file | a failure naming the file it found and the directories it may read |
| `![](../secrets/creds.svg)` | the same, one directory up | the same failure |
| `![](assets/link.svg)` where `link.svg` is a symlink to `/home/me/.ssh/id_rsa` | the target, verbatim | the same failure |

An `.svg` is the sharp case, because it is a document rather than a picture: reading
somebody's `~/.aws/credentials` is one `![a](…)` away whether what reaches the deck is its
bytes or only what was drawn out of them (see [Image formats](#image-formats)). The deck did
not have to be trying — a deck written by a model, from a file it was given, is enough.

A library of images a deck draws from by name rather than shipping is a real case, so the
roots are a constructor argument. It is the program's decision, made before a deck is read:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

mkdir(__DIR__ . '/brand');
$image = imagecreatetruecolor(40, 20);
imagefill($image, 0, 0, imagecolorallocate($image, 10, 200, 30));
imagepng($image, __DIR__ . '/brand/dot.png');

$deck = (new DeckParser())->parse("# One\n\n![a dot](brand/dot.png)\n");

(new PresentationRenderer(__DIR__, imageRoots: [__DIR__ . '/brand']))->render(
    $deck,
    sys_get_temp_dir() . '/deck.pptx',
);

$zip = new ZipArchive();
$zip->open(sys_get_temp_dir() . '/deck.pptx');

echo str_contains(implode(',', array_map(
    static fn (int $i): string => (string) $zip->getNameIndex($i),
    range(0, $zip->numFiles - 1),
)), 'ppt/media/') ? "embedded from the allowed root\n" : "not embedded\n";
```

```text
embedded from the allowed root
```

What a deck writes is never a way to widen that list. A path naming a stream wrapper —
`phar://`, `http://`, `file://` — is refused as well: PHP hands such a name to the wrapper it
says, and a deck has no way to mean one by it.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Render\PresentationRenderer;

$image = imagecreatetruecolor(40, 20);
imagefill($image, 0, 0, imagecolorallocate($image, 10, 200, 30));
imagepng($image, __DIR__ . '/dot.png');

$deck = (new DeckParser())->parse("![a dot](dot.png)\n");
$path = sys_get_temp_dir() . '/deck.pptx';

(new PresentationRenderer(__DIR__))->render($deck, $path);

$zip = new ZipArchive();
$zip->open($path);

$media = [];

for ($i = 0; $i < $zip->numFiles; $i++) {
    $media[] = $zip->getNameIndex($i);
}

$embedded = array_values(preg_grep('#^ppt/media/#', $media));

echo count($embedded), " image under ppt/media/\n";
echo str_starts_with($embedded[0], 'ppt/media/') ? "embedded, not linked\n" : "linked\n";
```

```text
1 image under ppt/media/
embedded, not linked
```

The image is embedded in the file rather than linked to it, so a deck that travels keeps
its pictures. The part's name is PHPPresentation's own numbering and is deliberately not
asserted here.

### Image formats

A `.pptx` carries GIF, JPEG, PNG and SVG, and a package may not declare a media type
outside that set. PHPPresentation does not enforce it for a file it is handed a path to: it
writes whatever media type it finds, so a WebP went into the package as `image/webp` and
the deck rendered without complaint and opened with the picture missing. The format is
checked before anything is built instead.

This library carries **GIF, JPEG and PNG** and draws an **SVG** — see
[What an SVG costs you](#what-an-svg-costs-you) for why the fourth one is not carried and
what carrying it would have produced.

A format GD can decode — a WebP or a BMP, the two a deck is most likely to name — is
converted to PNG and the picture is in the deck. The part *is* a PNG, so the conversion is
visible in the size of the file rather than done quietly. The format is read from the
header rather than the extension, so a WebP called `logo.png` is converted rather than
declared as a PNG it is not.

A file that is not an image at all is refused:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

file_put_contents(__DIR__ . '/diagram.png', 'not an image, whatever it is called');

try {
    (new PresentationRenderer(__DIR__))->render(
        (new DeckParser())->parse("![a diagram](diagram.png)\n"),
        sys_get_temp_dir() . '/deck.pptx',
    );
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
Slide 1 shows "diagram.png", which this PHP cannot read as an image at all — a truncated download, or something that is not one. Convert it to GIF, JPEG or PNG first.
```

So are a format nothing here can decode — an ICO, say — and a file whose payload was cut
short, which measures perfectly and is still not an image anybody can draw.

An SVG is taken on its extension and never measured by `getimagesize()`: it cannot read one
that sizes itself by `viewBox`, and before PHP 8.5 it could not read one at all. Every other
carried format is a raster, so it is measured, and a picture that claims more than
**4096 × 4096 pixels** is refused before anything opens it — which is where the ceiling does
reach an SVG too, one rendering later:

```
Slide 1 shows "bomb.png", which measures 50000 x 50000 pixels. Decoding it is about 9.3 GB of memory, and this render opens no picture over 16777216 pixels: scale it down before putting it in a deck.
```

That is a decompression bomb — a hundred bytes on disk, gigabytes of memory the moment it
is decoded — and the size is out of the values `getimagesize()` had already returned rather
than out of a second look at the file.

### What an SVG costs you

**An SVG is drawn, and the drawing is what goes in.** The format does have a part for a
vector and `ContentTypes` declares it, and writing that part is what produced a deck
PowerPoint cannot show. Its own anatomy is a raster in `a:blip` with an `asvg:svgBlip`
extension on the same element pointing at a second relationship; PHPPresentation writes one
relationship and points both the raster and the vector at it. No schema check sees that —
the part and the relationship are well-formed, and only opening the deck shows the gap — so
the file is drawn here instead and the part in the package is a PNG.

That is a loss, and it is the price:

- the deck carries a raster, so a diagram is a picture at the size it was drawn and nothing
  more. Zoom in far enough and it is pixels.
- what the raster shows is what *this machine's* rasteriser shows. `ext-imagick` is the
  rasteriser, and a build of it with no SVG delegate — ImageMagick's own renderer rather
  than librsvg — does not draw `<text>` or `<path>` at all. Measured on this repository's
  own `diagram.svg`: the background, the circle and the panel came through, and the
  chevron and the words were not in the raster.

So the extension is asked whether it can draw a letter rather than whether the `SVG` format
is registered, because a build that answers yes to the second question and no to the first
returns a picture with its words missing and says nothing. A deck naming an SVG on such a
build is refused rather than rendered:

```
Slide 3 shows "diagram.svg", which is SVG. A .pptx holds a vector only beside a raster of it, and this PHP cannot draw one: ext-imagick is not loaded, or the SVG delegate it was built with will not draw a letter. Install ext-imagick, or put a PNG of the drawing in the deck.
```

A file this build's delegate will not read at all is refused the same way, with a message
that says the file rather than the extension — an SVG that is not one, or markup the
delegate cannot draw.

**`ext-imagick` is optional**, and the `suggest` in `composer.json` says what it buys. GD
has no way to read a vector in any PHP version, so there is nothing else to fall back to and
nothing to fall back *to* silently.

The `MAX_PIXELS` bound above reaches an SVG one rendering behind every other format. A file
that sizes itself by `viewBox` says how big its coordinate system is, not how big a picture
it is, so the ceiling is measured on the raster and the number in the failure is the
raster's.

The containment rule further up still applies: an SVG is read from a directory the caller
allowed, like any other picture, and what is inside it is parsed by a rasteriser rather than
by PowerPoint.

### What the theme reaches

The twelve colours of `theme.yml` are written into the presentation's colour scheme, which
is what PowerPoint's colour picker reads, so a theme edited in the application offers the
theme's own swatches. The page behind every slide, the type on it and the panels it fills
follow `dark:` — see [Dark themes](#dark-themes). The `heading`, `body` and `mono` fonts are
applied to the runs that use them, because a `.pptx`'s font scheme is not reachable from
here.

The faces a theme names are also the faces its text is measured with, and there is a table
of advance widths for every face the shipped themes name: Calibri, Cambria, Arial, Arial
Narrow, Georgia, Inter and Roboto. The monospaced faces have their advance rather than a
table, because every character in one advances by the same amount: Consolas is measured at
550 units to the em, Menlo at 602 and JetBrains Mono at 600. A face with no table of its own
is measured with the reference face's widths — the ones every face was measured with before
there were tables of their own — and the face is named by
`PresentationRenderer::unknownFonts()`, one entry for every place it was named: a slot of
the theme, a text style of it, a box the deck placed itself, a box of a template's chrome,
the number of a slide, or an attribute a word carries.
A caller that would rather have no file than a file whose text was measured with another
face's widths asks for the strict renderer, and gets `UnknownFont` naming the faces there
are tables for.

A face a word writes for itself is reported the same way: `:style[Corp]{font="Comic Sans
MS"}` is drawn in that face and measured with the reference face's widths, and the report
names the place it was written in — `a font attribute on slide 1` — because the face alone
does not say where to change the name.

Two limits worth knowing. All twelve slots are written whether a shape uses them or not:
DrawingML's `CT_ColorScheme` is twelve required elements, so a scheme missing one is an
invalid theme part, and `accent2`–`accent6` and `folHlink` are written because the format
leaves no way to leave them out. And a colour reaching a *shape* is written as `a:srgbClr`,
not as an `a:schemeClr` naming the slot — PHPPresentation's writer emits `a:srgbClr` for
every `Color` it is handed, `SchemeColor` included. So re-theming in PowerPoint changes the
swatches the picker offers; it does not restyle the bullets, rules and text already on the
slides. The colour map the master writes says which slot each of `bg1`, `tx1`, `bg2` and
`tx2` is, and it is written from the same four the shapes are painted with rather than
independently of them — but it is the theme that decides, not the map: a shape's colour is
resolved here and written out as hex, and the map is never consulted for it again.

A `styles.yml` beside a theme is **refused**. Its slots are the Word half's vocabulary and
the shipped themes wrote `.docx` style ids, which a `.pptx` has no use for; mapping them onto
shapes would be inventing a vocabulary nobody wrote down. It is refused rather than ignored,
because a file that is quietly not read is a theme that looks like the one its author wrote
and is not — see [The files a theme used to be made of](#the-files-a-theme-used-to-be-made-of).

A theme's `textStyles:` section **is** read, and it is the one part of a theme that says
something about the words inside a box rather than about the box — see
[Inline styles](#inline-styles). A style that sets an attribute nobody reads still fails when
the theme is loaded, so a typo in it is never rendered as silence either.

### Frontmatter

The set of directives is closed, and anything outside it is a failure that names the set:

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

try {
    (new PresentationRenderer())->render(
        (new DeckParser())->parse("---\ntransition: fade\n---\n\n# One\n"),
        sys_get_temp_dir() . '/deck.pptx',
    );
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
The frontmatter of slide 1 names "transition", which is not a directive. The directives are: title, name, level, layout, theme, author, description, template, templates-file, template-settings, deck-settings, background, background-gradient, background-angle, background-radial, theme-variables.
```

Slidev accepts dozens of directives this library does not read, so a deck written for it will
often not render. That is the trade, and the message is what makes it workable: it names
every directive that does something, so the fix is to edit the front matter rather than to go
looking for what is missing.

`theme`, `author` and `description` describe the deck rather than a slide, so they belong in
slide 1's front matter. On any other slide they are a failure that says so, because two
slides that both name a theme is a deck that renders one of them and says nothing about the
other. `deck-settings:` is the deck's in the same way, and it belongs in slide 1's front
matter for the same reason.

Every slide is checked before anything is built, so a deck whose fourth slide names a
directive nobody reads fails before it has written a byte rather than leaving a half-finished
file where a whole one was expected.

### A slide's background, and its own values

A slide may name the background it is drawn on, and it may name the theme's values for
itself.

```markdown
---
layout: blank
background: accent1
---

---
layout: blank
background-gradient: "accent1,dk1@50,lt2"
background-angle: 45
---

---
layout: blank
theme-variables:
  colors:
    accent1: "#7AA2F7"
---
```

| Key | |
| --- | --- |
| `background` | the slide's background: one colour |
| `background-gradient` | the background's stops, as a shape's are |
| `background-angle` | the angle in degrees |
| `background-radial` | the background runs from the middle outwards |
| `template-settings` | the settings of the **template** a definition names, under the same keys |
| `deck-settings` | the settings of the **deck**, under the same keys, in slide 1's front matter |

The background of a slide is the slide's own: the master keeps the theme's page colour for
the slides that name no background. A background is one colour or one gradient, and the two
together are refused. A background of a colour has neither an angle nor a radial flag, so
`background-angle` or `background-radial` with `background` is refused as well.

`theme-variables:` is a **`theme.yml`**: the same keys, the same names, the same spelling,
read by the reader that reads the theme's own file — `dark:`, `colors:`, `fonts:` and
`style:`. A slide's values are laid over the template's, the template's over the deck's and
the deck's over the theme's, and one value laid over another leaves the rest alone: a slide
that names one colour leaves the other eleven as they were.

`template-settings:` holds the same keys, for the **template** rather than the slide: a
definition carries them, and every slide that draws that template gets them. See
[Slide templates](#slide-templates).

`deck-settings:` holds the same keys again, for the **deck** rather than the slide. It is
written in slide 1's front matter — which is the deck's own — and every slide of the deck is
drawn with it:

```markdown
---
theme: corporate-dark
deck-settings:
  background: "#101014"
  theme-variables:
    colors:
      accent1: "#123456"
---
```

The ordinary keys mean the **slide's** own everywhere, which is what the rule wants: a key
that holds somebody else's settings says whose. So the precedence is **slide → template →
deck → theme** — a slide's own settings are laid over the template's, the template's over
the deck's, and the deck's over the theme's. A slide that names a background of its own is
painted on it, and a slide that names a value of its own is drawn in it.

`deck-settings:` on any other slide is a failure that says so, like `theme:`: it is the
deck's, and the deck's frontmatter is the first slide's.

The four roles the theme has — the page, the ink, the subtle ink and the panel — sit on
**four different slots**, so overriding a slot moves exactly one of them, and `dark:` says
which way round they go. There is no `ink:` and no `panel:` to add: the theme's own model
says which is which.

**A slide's background does not change the colour its text is drawn in.** The library does
not judge, and a dark slide with dark text is a slide the author wrote. `theme-variables:`
is the way to change the text's colour with it.

**A template's chrome is drawn in the theme's colours, not the slide's.** The chrome of a
template is read once, before the slides are drawn, and every slide that draws that template
draws the same shapes — so a slide that overrides a colour gets the deck's colour in the
template's wordmark and its rule. The shapes the slide places itself are the slide's.

### In the body of a slide

This format is Markdown and pairs of colons. Slidev nests content in a step comment, a
`v-*` element and a `:::` container fence, and neither of the other two lands where a person
would read prose — so both are failures naming the spelling that would have worked, rather
than shapes carrying the directive's own text. A leaf directive under a name this library
does not draw is a third, and refused the same way: `::foo`, `::foo[label]{attrs}` painted
onto the slide would reach it as prose reading `::foo`, which is a deck that renders while
showing the mistake. The two names a leaf may carry are `click` and `column`, and `note` is
not one of them because a note is `::note`, its text, and a closing `::`. An HTML comment is
refused too, because a step is `::click` here and a comment is a deck written for a tool
whose step marker this one does not read. A plain HTML tag is none of those and is still
text: `<b>` is not a directive, and this library has no opinion about what a deck says about
HTML.

An **inline** directive — `:name[text]` — is a [text style](#inline-styles), and one under a
name the theme does not have is refused the same way: it is a name somebody has to change,
and the message names the styles the theme does have. It used to be drawn as its own source
text, which is the Word half's behaviour and the opposite of this one's.

### What Slidev writes and this does not read

Slidev's in-slide spelling for two of those is different, and a deck carrying it is refused
rather than drawn. Each refusal names what would have worked:

| Slidev writes | Here |
| --- | --- |
| `<!-- v-click -->` | `::click` on a line of its own |
| `<!-- v-click="3" -->` | `::click=3` on a line of its own |
| `::left::` and `::right::` | `::column` once per column |

The first two arrive as an HTML comment and are refused as one, quoting the comment; the
last arrives as a leaf directive under a name this library does not draw, and is refused as
one. Nothing is inferred from either: a step marker is `::click` here, and a column is a
marker rather than a named half.

Slidev also puts two columns in the frontmatter, under `layout: two-cols`. The role here is
`two-column`, and `two-cols` is refused as a name this library does not have. A `::column`
needs a layout with more than one column to move into — under `layout: content` it is
refused as a column that layout has no room for, which is the same refusal in the other
direction.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\PresentationRenderer;

foreach ([":::note\nHello.\n:::\n", "<v-click>Hello.</v-click>\n"] as $slide) {
    try {
        (new PresentationRenderer())->render(
            (new DeckParser())->parse($slide),
            sys_get_temp_dir() . '/deck.pptx',
        );
    } catch (Exception $failure) {
        echo $failure->getMessage(), "\n";
    }
}
```

```text
Slide 1 opens the container ":::note", which is not something a slide draws. Three colons open a step region as ":::click" and close it as ":::"; a placed text block is ":::content" with its Markdown between the fences; divide a deck with a "---" line, write a section as a heading, and write a note as a quote: "> ".
Slide 1 has the element "<v-click>", which is not something a slide draws. A step is "::click" on a line of its own, and there is no other element.
```

## Reading a deck back

The other direction: a `.pptx` becomes the Markdown this library writes decks in, so a deck
somebody else made can be taken apart, edited as text, and put back together in another
design.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\PowerPointToMarkdown;
use MarkdownPresentation\Render\PresentationRenderer;
use MarkdownPresentation\Reverse\Options;

$path = sys_get_temp_dir() . '/deck.pptx';

(new PresentationRenderer())->render(
    (new DeckParser())->parse("# One\n\nText.\n"),
    $path,
);

echo (new PowerPointToMarkdown($path, new Options(mediaDirectory: null)))->convert();
```

```text
---
title: "One"
author: "markdown-office"
---

# One

Text.
```

The frontmatter carries what the deck said about itself — its title, its author and its
description. The title is the deck's own where it has one, and the first slide's where it
has not: PHPPresentation gives every deck the title `Untitled Presentation`, and that is
its own default rather than a title somebody wrote. The frontmatter is the first slide's,
and a `title:` in it is that slide's title — so a deck whose title is on its slide and
nowhere else keeps it. The author is the deck's own, and the name PHPPresentation gives a
deck that carries none — `Unknown Creator` — is a name nobody wrote, so a deck carrying it
carries no author.

What comes back is the text and the structure. What does not is the design: the type sizes,
the colours and the geometry live in the theme and the master, and neither travels to a new
deck. A `.pptx` records what is on a slide, not how it was drawn.

| In the deck | In the Markdown |
| --- | --- |
| the title placeholder | the heading of the slide |
| the subtitle placeholder | a paragraph under it |
| a body placeholder | a list |
| a text box | a paragraph |
| a picture | an image, written out beside the deck |
| a table | a Markdown table |
| the speaker's note | a `::note` block |
| the background of a slide | the frontmatter that names it: `background:`, or `background-gradient:` with its angle |
| the gradient of a shape | the `gradient` attribute, with the places its stops are at |
| the date, the footer and the slide number | nothing |
| a free shape | nothing, unless `preserveGeometry` says otherwise |

The order is the order the slide lists its shapes in, which is the order they were put on
it. A slide is a set of boxes rather than a flow, and the order the file records is the one
claim about the reading order that the file itself makes.

### Keeping the geometry

A deck read back into Markdown comes back as text, and the shapes it placed itself are left
out of it: the design of a deck is in its theme and in its master, and a new deck draws its
own. A deck that is *taken apart* rather than edited wants the other answer, and
`preserveGeometry` is the switch that gives it:

```php
echo (new PowerPointToMarkdown($path, new Options(
    mediaDirectory: null,
    preserveGeometry: true,
)))->convert();
```

A free shape then comes back as the free shape it is, with the box it was given and the
colour it was painted:

```markdown
::roundrect{left=10% top=40% width=30% height=20% fill=4472C4}

:::content{left=50% top=40% width=30% height=20% color=000000 font-size=16}
Text in a free box.
:::
```

The box is written as a percentage of the slide, because a shape is placed relative to the
slide rather than in the pixels of one page size. A shape that runs off the edge is written
with `bleed=true`, because a shape off the edge is refused by the renderer unless it says so.

**The paint travels with the box.** A shape comes back with the colour it was filled with and
the colour it was stroked in, and a free text block comes back with the colour and the size of
the type in it. A rule is a stroke and not a fill, and a rule that comes back with no colour is
a rule nobody can see.

What still does not travel is what a shape is besides its box and its paint: the theme slot a
colour came from (the colour is written as the colour it resolved to), the shadow it casts, the
corner radius of a rounded rectangle, the layer it was drawn on and the anchor of its box. And
one thing the format cannot say: a border is born black, and a reader cannot tell a border that
was never given a colour from one that was given black — so a stroke of pure black comes back as
no stroke at all.

**Two things are the design and do not travel.** The `layout:` of a slide is not in the file:
the role is a thing the deck said, and what the file holds is a layout part, which is the
design. And a picture the deck placed comes back as a picture — its bytes and its alt text —
because where a picture sits is part of the design and not part of the picture.

### What the round trip does not keep

These are the distinctions a `.pptx` does not record, and what comes back in their place:

- **the design.** A type size, a colour and a position are in the theme and the master, and
  the new deck draws its own.
- **the layout.** A slide with two columns becomes a slide with two lists. The text of each
  column keeps its order; the columns do not.
- **the underline.** PowerPoint has it and Markdown has no way to say it, so a deck whose
  emphasis is underlined comes back with the emphasis gone. Bold, italic and strike-through
  come back as themselves.
- **a text style.** A word drawn in a [named style](#inline-styles) comes back as the word,
  without the style and without the colour it was drawn in. The label of a style is plain
  text and its syntax has no escape, so a word whose text carries a bracket cannot be
  written back as a style at all; a round trip that drew the colour of some words and not
  others would be a deck whose design depended on the text in it.
- **a link inside a run.** A shape whose text is a link comes back as a link; a word inside
  a paragraph that is a link does not.
- **a chart.** A chart is a drawing, not prose. It is left out rather than half-read.
- **a slide's own theme values.** A slide that names the theme's values for itself has them
  resolved into literal colours on the way out, and the slot a colour came from is in the
  theme — so a deck read back says what the colours are and not which slots they were.
  The background of a slide is not lost this way: it is written as the frontmatter that names
  it, and the places a gradient's stops are at travel with it.

## Themes

A theme is a **directory**, and only `theme.yml` is required — a path may name that file
instead of the directory holding it. Nothing is compiled and nothing is a PHP class:

```
themes/corporate-dark/
├── theme.yml        required   the look, the layout roles, the named text styles
├── template.pptx    optional   PowerPoint template: where the layouts put their boxes
├── README.md        optional   attribution
└── LICENSE          optional
```

The theme's own file carries two sections beside its values, and both are optional:

| Section | What it holds |
| --- | --- |
| `layouts:` | which layout of the theme's master each of the eight roles gets |
| `textStyles:` | the named text styles: the words inside a box |

A theme with no `layouts:` section is drawn with the library's own mapping — the eight
Office names that every theme shipping with this library carried in a file of its own:

| Role | Layout |
| --- | --- |
| `title` | Title Slide |
| `content` | Title and Content |
| `two-column` | Two Content |
| `section` | Section Header |
| `blank` | Blank |
| `image-text` | Picture Left |
| `image-title` | Picture with Caption |
| `image-slide` | Full Bleed Picture |

A theme **with** a `layouts:` section has the whole mapping: a role the section does not
name is a role the theme does not map, and a deck that asks for one is told which roles the
theme does map.

A theme holds the values a deck is drawn with, and a deck's own settings are laid over
them: a slide's own values, the values of the template it draws, and the deck's — in that
order. See [A slide's background, and its own values](#a-slides-background-and-its-own-values).

The tools that come with the library are in `tools/`:

| Tool | What it is |
| --- | --- |
| `tools/phpstan.sh` | Fetches the analyser by checksum and runs it at the level `phpstan.neon.dist` configures |
| `tools/render-with-powerpoint.applescript` | Opens each built deck in Microsoft PowerPoint and exports a PDF. A developer tool: only the question it asks about a finished PDF is in the test suite, because CI has no PowerPoint |
| `tools/pdf-is-complete.sh` | Whether a PDF has been written whole, which is what the PowerPoint tool waits for before it copies one out. The one part of that tool the test suite can check, because it needs no PowerPoint to answer |
| `tools/build-powerpoint-fixtures.sh` | Rebuilds the two decks in `tests/fixtures/powerpoint/`, which were authored in PowerPoint rather than written by hand |

Five themes ship with the library, and they are five different decks rather than one deck in
five swatches — see [Type scale and rhythm](#type-scale-and-rhythm). Here is one of them,
which is the file on disk:

```yaml path=themes/corporate-dark/theme.yml
# A dark briefing deck read on a projector in a room with the lights down. Everything about it
# is bigger than the default and nothing about it is lighter: wide margins, a heavy rule, the
# largest body type of the three, and a heading in the accent rather than in the ink the body
# text is — which is the one treatment that reads at the back of a room.
name: Corporate Dark
description: Dark corporate deck for technical briefings.
author: markdown-office
dark: true
colors:
  dk1: "#1E1E2E"
  lt1: "#CDD6F4"
  dk2: "#181825"
  lt2: "#BAC2DE"
  accent1: "#89B4FA"
  accent2: "#A6E3A1"
  accent3: "#F9E2AF"
  accent4: "#F38BA8"
  accent5: "#CBA6F7"
  accent6: "#94E2D5"
  hlink: "#89B4FA"
  folHlink: "#CBA6F7"
fonts:
  heading: Inter
  body: Roboto
  mono: JetBrains Mono
style:
  margin: 48
  gutter: 24
  block: 16
  rule: 4
  body: 18
  title: 32
  cover: 46
  section: 50
  headings: [26, 23, 21, 19, 17]
  leading: 1.32
  heading-weight: bold
  heading-ink: accent

# Named text styles: the words inside a box, written in a deck as `:brand[Corp]`.
# The properties are the same eight the inline style attributes have, and a size is in
# points as it is everywhere else.
#
# The brand is the theme's own accent, which is what the headings are painted in, and the
# muted style is the quiet ink a caption is written in — a step down from the body, which
# is what a caption is on a slide rather than in a document.
textStyles:
  brand:
    color: accent1
    bold: true
  muted:
    color: lt2
    size: 14
```

**One of them brings the named styles.** `corporate-dark` carries a `textStyles:` section
with a `brand` and a `muted`, so a deck can write `:brand[Corp]` against a theme that
ships with the library rather than against one of its own.

The colours are DrawingML's twelve. The longer spellings an earlier draft of the
concept used — `dark1`, `light1`, `dark2`, `light2`, `hyperlink`,
`followedHyperlink` — are accepted on input and normalised to DrawingML's own names,
because a theme written with them is otherwise a colour slot PowerPoint does not
have. A theme that names one accent and says nothing about the rest keeps Office's
for the others, so the colour scheme it produces is always complete:

```php
use Symfony\Component\Yaml\Yaml;
use MarkdownPresentation\Theme\Theme;

$theme = Theme::fromArray(Yaml::parse("name: Sparse\ncolors:\n  dark1: \"#101010\"\n"));

echo $theme->colour('dark1'), ' ', $theme->colour('dk1'), "\n";
echo $theme->colour('accent1'), "\n";
```

```text
#101010 #101010
#4472C4
```

### Dark themes

`dark: true` says the page is dark. It renames no colour — `dk1` is still the dark
one and `lt1` the light one — it says which of the two plays which part, which is
what PowerPoint's own dark themes do with the colour map rather than with the
palette:

```php
use Symfony\Component\Yaml\Yaml;
use MarkdownPresentation\Theme\Theme;

$dark = Theme::fromArray(Yaml::parse("name: Night\ndark: true\n"));

echo $dark->isDark() ? 'dark' : 'light', "\n";
echo $dark->page(), " paints the page, ", $dark->ink(), " paints the type\n";
echo $dark->panel(), " fills a panel, ", $dark->subtleInk(), " paints the quiet type\n";
```

```text
dark
dk1 paints the page, lt1 paints the type
dk2 fills a panel, lt2 paints the quiet type
```

Those four are the master's colour map — `bg1`, `tx1`, `bg2`, `tx2` — asked of the
theme rather than read off the master, so a shape and the master that paints it
cannot disagree about which slot is which. Most of what reaches a shape reaches it
through them: body text, titles and table cells in `tx1`; quotes and a code block's
own text in `tx2`; a code block and a table's header row filled with `bg2`; the page
behind every slide in `bg1`.

Two things do not, and a theme sees both. A heading is painted `accent1` rather than
`tx1` where `style:` sets `heading-ink: accent`, and a bullet and a thematic break's
bar are painted `accent1` outright. That is what the colour scheme is for: PHPPresentation
writes every colour as a literal `a:srgbClr`, so re-theming the deck in PowerPoint
restyles the picker's swatches and not the shapes already on the slides.

A flag that is not a boolean is a failure, because a theme written `dark: yes` would
otherwise render light with nothing saying so:

```php
use Symfony\Component\Yaml\Yaml;
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Theme\Theme;

try {
    Theme::fromArray(Yaml::parse("name: Night\ndark: yes\n"));
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
In "theme.yml": "dark" is not true or false.
```

### Resolution order

A deck names a theme, and the name is looked for in this order:

1. an explicit path — anything with a `/` in it, written from the deck's own directory —
   or the working directory, where the deck has none — unless it names an absolute one;
2. `./themes/<name>` beside the deck;
3. `./themes/<name>` beside the working directory;
4. a theme in a root the calling program allowed;
5. a theme that ships with the library;
6. nothing, which is a failure listing every name that *did* resolve.

The deck's own directory comes before the working directory's because a deck and its
theme are one thing: the theme sits in `themes/` under the directory the deck is in, and
the program rendering the deck knows where that is. A deck rendered by its path finds its
theme whichever directory the render runs in.

```php
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Theme\ThemeResolver;

$root = (string) getenv('MARKDOWN_PRESENTATION_ROOT');
$resolver = new ThemeResolver($root);

echo implode(', ', $resolver->available()), "\n";

try {
    $resolver->resolve('corprate-dark');
} catch (Exception $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
corporate-dark, default, dense, minimal, pitch
There is no theme named "corprate-dark". Available: corporate-dark, default, dense, minimal, pitch.
```

Falling back to the default theme instead would produce a deck in the wrong colours
with nothing in the output to say so, which is the failure mode this whole library is
built to avoid.

A theme named by a path — anything with a `/` in it — is loaded from wherever it is. The
path is written from the deck's own directory, the way a relative image path is, and
`beside()` is how the resolver is told where the deck is: the renderer hands it its own
directory, which is the directory a relative image path in the deck resolves against.

```php
use MarkdownPresentation\Theme\ThemeResolver;

$root = (string) getenv('MARKDOWN_PRESENTATION_ROOT');
$theme = (new ThemeResolver())->beside($root)->resolve('./themes/minimal');

echo $theme->theme()->name(), "\n";
echo $theme->directory(), "\n";
```

```text
Minimal
<root>/themes/minimal
```

A path that names an absolute one is read as it stands, and a path may name the manifest
itself rather than the directory holding it. The theme is then that file, and the layouts,
the styles and the template beside it are the theme's own:

```php
use MarkdownPresentation\Theme\ThemeResolver;

$root = (string) getenv('MARKDOWN_PRESENTATION_ROOT');
$theme = (new ThemeResolver())->beside($root)->resolve('./themes/minimal/theme.yml');

echo $theme->theme()->name(), "\n";
echo $theme->directory(), "\n";
```

```text
Minimal
<root>/themes/minimal
```

Only a `theme.yml` is a manifest, so a file of another name named as the theme is a file
beside a theme rather than the theme itself. The name the deck wrote is what decides that,
not the name the file carries once it has been resolved — so a `theme.yml` that is a link to
a file of another name is still the manifest, and the roots below still hold the file it
reaches.

**A theme path has to land inside the deck's own directory, the working directory, the
built-in themes, or another root the resolver was given.** A `theme:` is a path a deck
writes, so the same rule as an image's applies, and the reason is more than tidiness: a
deck naming no `author` of its own takes `dc:creator` from the theme it was rendered in,
so `theme: ../../secrets/theme.yml` was a way to ask for an arbitrary file's `author:`
line and be handed it in `docProps/core.xml` of the download. `../`, an absolute path
elsewhere and a symlink out of the tree are all refused, and the failure names the path it
found and the roots it may read:

```
The theme "../secrets" is at "/srv/decks/../secrets" rather than one this render may read (/srv/decks). Copy it under one of those directories, or give the ThemeResolver that directory as one of its additional roots.
```

**The files inside a theme are held to the same roots.** A directory that is inside them
may hold a `theme.yml` that is a link out of them, and the file the link reaches is read
as readily as one beside it — the `theme.yml` and the `template.pptx` are each resolved and
held before they are used, and the refusal names the file it found and the roots it may
read. A link that resolves *inside* the roots is a file like any other, so a theme laid out
with links still reads.

A shared library of themes beside the project is a real case and is reachable, as a
constructor argument — `new ThemeResolver($root, roots: ['/srv/themes'])` — because that is
the program's decision and never the deck's. A root is a directory of themes, the way the
themes that ship with the library are one: a name is looked for in it directly, and the
themes in it are named in the list of the themes that resolve.

### Layout roles

A deck writes `layout: two-column`, not `layout: "Two Content"`. The theme maps the
portable role onto whatever its own template calls that layout, so the same deck
works against any theme that maps the role:

```php
use MarkdownPresentation\Theme\ThemeResolver;

$theme = (new ThemeResolver((string) getenv('MARKDOWN_PRESENTATION_ROOT')))->resolve('corporate-dark');

echo $theme->layout('two-column'), "\n";
echo implode(', ', $theme->roles()), "\n";
```

```text
Two Content
title, content, two-column, section, blank, image-text, image-title, image-slide
```

A name that is not one of them, and a role the theme does not map, are both failures
that name the alternatives — because the author of the deck can act on that and nobody
else can. Here a theme whose template maps only two roles:

```php
use MarkdownPresentation\Exception\UnknownLayoutRole;
use MarkdownPresentation\Files\DiskFinder;
use MarkdownPresentation\Theme\ThemeLoader;

$root = (string) getenv('MARKDOWN_PRESENTATION_ROOT');

$theme = (new ThemeLoader())->load(
    'sparse',
    'sparse',
    new DiskFinder(theme: [$root . '/tests/fixtures/themes']),
);

foreach (['three-column', 'section'] as $role) {
    try {
        $theme->layout($role);
    } catch (UnknownLayoutRole $failure) {
        echo $failure->getMessage(), "\n";
    }
}
```

```text
"three-column" is not a layout role. The roles are: title, content, two-column, section, blank, image-text, image-title, image-slide.
The theme "Sparse" maps no "section" layout. It maps: title, content.
```

### Type scale and rhythm

`style:` is the part of a theme that decides what a slide looks like rather than what colour
it is. Without it three themes are the same deck in three swatches: the same type at the same
sizes, the same margins, the same gaps, and a reader who saw all three would remember the
palette and nothing else.

| Key | What it decides | Unit |
| --- | --- | --- |
| `margin` | The space left all the way round the page. Every band on the slide is a multiple of it, so widening the margin moves the title, the body and the gap between them together | px |
| `gutter` | The gap that separates rather than encloses: two columns, a bullet from its text, one level of a list from the one above | px |
| `block` | The gap after a paragraph — in a frame and between two shapes. Every other gap is a fraction of this, or a function of a heading's own size | px |
| `rule` | How thick a thematic break's bar is drawn. The room it occupies is the layout's, not the theme's | px |
| `body` | The size body text and list items are drawn at | pt |
| `title` | The size a content slide's title is drawn at | pt |
| `cover` | The size the title layout's title is drawn at | pt |
| `section` | The size a section layout's title is drawn at | pt |
| `headings` | The size a heading in a body is drawn at, by depth, shallowest first. A scale that runs out keeps its last size rather than failing | pt, a list |
| `leading` | The multiple of a line's own height one line is drawn at | a number |
| `heading-weight` | `bold`, or `regular` for the heading face's own reading weight | a word |
| `heading-ink` | `ink` for the colour the body text is in, or `accent` for the theme's accent | a word |

Every key is optional and takes the library's own value where a file does not mention it, so
a theme that names one thing — a wider margin, a heavier rule — and leaves the rest alone is a
theme that works:

```php
use Symfony\Component\Yaml\Yaml;
use MarkdownPresentation\Theme\Theme;

$theme = Theme::fromArray(Yaml::parse("name: Wide\nstyle:\n  margin: 64\n  heading-ink: accent\n"));
$style = $theme->style();

printf("%dpx margin, %dpt body, %dpx rule\n", $style->margin(), $style->body(), $style->ruleWeight());
printf("body: %dpt  title: %dpt  headings: %s\n", $style->body(), $style->title(), implode('/', $style->headings()));
```

```text
64px margin, 16pt body, 2px rule
body: 16pt  title: 28pt  headings: 22/20/18/16/14
```

Two things are deliberately *not* in it. The code and table sizes stay with the library, because
a table is legible at twelve points whatever the body text is set at and tying the two together
would make a deck with a large body unreadable in its own tables. And a **title's** ink is the
body ink whatever `heading-ink` says, because `heading-ink` is about a heading *in a body*; a
slide whose title were a different colour from its own text would read as two decks.

The four shipped themes are deliberately far apart on every one of these axes, which is what
makes the files in `examples/out/03-themes-*.pptx` and `examples/out/11-type-scale-*.pptx`
comparable: `default` is Office's palette at the library's own scale, `corporate-dark` is
larger and heavier throughout with its headings in the accent, `minimal` is a serif deck with
the widest margins, a hairline rule and headings in their own face's reading weight rather
than a synthesised bold, and `dense` is the one where the whole scale moves down at once — a
13pt body on a 28px margin, for a deck that has to hold a page rather than make a point.

Note that the names are about different axes: `minimal` is *dense in content*, with the
widest margins and the largest light-theme body, while `dense` is *dense in type*. A deck
that wants a great deal of text on a slide wants `minimal`; a deck that wants the type itself
smaller wants `dense`.

Because the air between blocks is a fraction of `block:` or a function of a heading's own
size, it follows a theme's type scale rather than standing still while the type moves: at
`dense`'s 13pt body a paragraph gap is 8px and at `corporate-dark`'s 18pt body it is 16px,
and a heading's air above it follows whatever that theme's `headings` scale says. The two
`11-type-scale` decks exist to be looked at side by side for exactly that reason.

### The files a theme used to be made of

A theme was a directory of up to five files, and three of them have become sections of the
one file that is left. They are **refused** when they are beside a theme, each with a message
saying what the reader has to do with the file:

```php
use MarkdownPresentation\Exception\RetiredThemeFile;
use MarkdownPresentation\Files\DiskFinder;
use MarkdownPresentation\Theme\ThemeLoader;

$root = (string) getenv('MARKDOWN_PRESENTATION_ROOT');
$finder = new DiskFinder(theme: [$root . '/tests/fixtures/themes']);

foreach (['with-layouts', 'with-text-styles', 'with-styles'] as $theme) {
    try {
        (new ThemeLoader())->load($theme, $theme, $finder);
    } catch (RetiredThemeFile $failure) {
        echo $failure->getMessage(), "\n\n";
    }
}
```

```text
The theme "with-layouts" has a "layouts.yml" beside it. A theme is one file: move its content into the "layouts:" section of its "theme.yml", and delete the file.

The theme "with-text-styles" has a "text-styles.yml" beside it. A theme is one file: move its content into the "textStyles:" section of its "theme.yml", and delete the file.

The theme "with-styles" has a "styles.yml" beside it. That file is the Word half's, and this half does not read it: its slots name Word styles, which a deck of slides has no use for. Delete it, and the theme is read again.
```

**A file that is quietly not read is a theme that looks like the one its author wrote and
is not.** The author renames a layout in the file beside the theme, the deck is drawn with
the old mapping, and nothing in the output says so — which is why the files are refused
rather than ignored.

The third of them is the Word half's, and this half loaded it for years without ever using
it. Its slots name Word styles, and a deck of slides has no use for them. **The halves part
at the look**: this half's is `dark:`, `colors:`, `fonts:`, `style:` and `layouts:`, the
Word half's is `styles:`, and a file carrying the other half's look is refused here. So
`styles.yml`, which holds the look in the Word half's vocabulary, is a file this half does
not read.

### Where a deck's files come from

The theme a deck names is looked for on disk — beside the deck, beside the working
directory, and among the themes that ship with the package — and the pictures a deck
names and the templates file it imports are read from disk as well. **The files a deck
names come from somewhere the caller chooses**, so a program that keeps its own files
somewhere else — in a database, say — says where they are with a **finder** and hands
it over wherever a deck's files are wanted:

```php
use MarkdownPresentation\Render\PresentationRenderer;
use MarkdownPresentation\Theme\ThemeResolver;

$finder = new MyFinder();   // a MarkdownPresentation\Files\FileFinder

$renderer = new PresentationRenderer(
    themes: new ThemeResolver(files: $finder),
    files: $finder,
);
```

A finder is four methods: `read()` and `path()` answer for one file, `themes()` lists
the themes that resolve and `files()` the files of one theme. The names it is asked for
are the library's own — `house/theme.yml` for a theme's manifest, `logo.png` for a
picture — and the role says which world a name is resolved in: `theme`, `picture` or
`document`.

**A finder answers; it does not refuse.** A file that is not there is `null`, and a
file that is out of reach is answered like any other: the question of what a render
may read belongs to the library, which holds the path a finder answered to its own
scope and refuses what is out of reach in its own words.

`Files\DiskFinder` answers out of directories on this machine, one list of bases per
role, tried in the order they are given. A program that brings no finder of its own gets
one for its **themes** — the directories of themes beside the deck, beside the working
directory and the ones that ship with the package. A picture falls back to the deck's own
directory, and so does the templates file it imports. The directories of themes on disk
remain the fallback, so a program with a finder of its own does not lose the themes that
ship with the package.

**A name that is already a path is the path, whatever the role.** A name beginning with
`/` names a file, and resolving it against a base would name a file nobody meant — so it
is taken as it stands, in the `theme` role as much as in any other.

**A theme's master is a file, and a file the library stages.** A `template.pptx` is a
package, and a package is opened as a file: a source that holds the master as bytes
rather than as a file has them staged into one, and the deck is drawn in the master's
geometry all the same. The staged file is the render's, and it is given back when the
render is over — nothing of the library's is left on the disk afterwards, whether the
render worked or not.

**A master the source cannot serve is refused by name.** A theme that carries no
master is a theme that works, and nothing is said about it. A theme that carries one
and a source that cannot hand it over is refused with
`MarkdownPresentation\Exception\UnservedTemplate` rather than drawn without: a deck
without the master's geometry is in the wrong design, with nothing in the file saying
so. The listing of a theme's files is what tells the two apart, and a source that
answers a path for a master it cannot serve is refused the same way.

## Loud failures

Every mistake above is an exception naming what would have worked instead, because
the deck being written is as likely to be written by a model as by a person, and a
model can act on a message and cannot act on a deck that quietly came out wrong.

```php
use MarkdownPresentation\Document\DeckParser;
use MarkdownPresentation\Exception\FencedFrontmatter;

try {
    (new DeckParser())->parse("```yaml\ntitle: Deck\n---\n\n# One\n");
} catch (FencedFrontmatter $failure) {
    echo $failure->getMessage(), "\n";
}
```

```text
Slide 1 opens with a fenced yaml block. Slidev reads that as frontmatter; this library does not, so it is refused rather than read as a code block. Delimit the frontmatter with "---" instead.
```

Everything this library reports extends `MarkdownPresentation\Exception\Exception`, so one
`catch` covers it without also catching the failures of the libraries underneath.
The failures a deck author can fix by naming something else extend
`MarkdownPresentation\Exception\InvalidInput` below it.

### What a failure repeats

A failure repeats the path it looked at, so a message reads
`Slide 1 shows the image "../logo.png", which is a file at "/srv/brand/logo.png" rather
than one this render may read`, and a message that names a `theme.yml` names the full path
to it.

**That repeats absolute paths of the machine that rendered the deck**, and that is a stated
choice rather than an oversight. For the person running this from a terminal it is the
useful half of the message: a deck written on one machine and converted on another resolves
its paths against the wrong directory, and the difference between `logo.png` and
`/Users/someone/deck/logo.png` is the whole of what is wrong. A failure that refused to say
where it looked would send the author to `find`, or — in a container — to nowhere at all.

The cost is real and it is worth stating rather than defending: a deck whose failure ends up
in a log, an issue tracker or a CI transcript carries the layout of the machine that
produced it. So:

- a deck this library renders is not untrusted input, because nothing untrusted gets to
  choose the paths in the message — see [Images](#images) and the theme resolution order
  for what a deck may point at;
- if your failures leave your machine, catch `MarkdownPresentation\Exception\Exception`,
  log `getMessage()` where your users can see it, and consider rendering with the paths you
  would not publish. There is no switch that turns the paths off, because a switch is
  something somebody would eventually get wrong.

Several sit beside those two rather than under `InvalidInput`:
`MarkdownPresentation\Exception\UnreadablePackage`, for a `.pptx` that cannot be opened and
a part of one that cannot be decompressed; `MarkdownPresentation\Exception\UnreadableDeck`,
for a deck this library cannot read; `MarkdownPresentation\Exception\UnpatchedDependency`,
when the installed PHPPresentation lacks what the library needs of it;
`MarkdownPresentation\Exception\NothingToConvert`, when there is nothing to convert;
`MarkdownPresentation\Exception\UnservedTemplate`, when a theme carries a master the
source of the theme cannot serve; and
`MarkdownPresentation\Exception\FileNotWritable`, when the result cannot be written. Nothing
a deck names fixes any of them — it is the disk, the download that stopped, the file that
was not a deck, the installer, the source that could not serve what it was asked for — and
a deck author told to go and rename something would go and rename something. They are all
still under the base class, so the same one `catch` reaches them.

```php
use MarkdownPresentation\Exception\Exception;
use MarkdownPresentation\Render\NotesColourMapPass;

try {
    NotesColourMapPass::applyTo(sys_get_temp_dir() . '/deck.pptx');
} catch (Exception $failure) {
    echo get_class($failure), ": ", $failure->getMessage(), "\n";
}
```

## Conformance

Splitting is checked against the real Slidev parser rather than a reading of it: every deck
in `tests/fixtures/slidev/expected.json` was run through `parseSync` at a pinned commit and
recorded, and each of the divergences this library takes deliberately is written down with
its reason. Rendering has no such oracle, so every claim it makes is a test asserting on a
part of the file it wrote.

[CONTRIBUTING.md](./CONTRIBUTING.md) says what the check is, which strictnesses were taken
and why, and what a change has to pass.

## How this page is checked

Every example on this page is a test. A fenced block followed by a fenced block of
expected output is a claim about what the first converts to, and the suite runs it
and compares the two exactly — a change to either side of the page fails the build.
That is why the `<ol class="deck">` above is HTML at all: the library renders none,
so `tests/Support/DeckHtml.php` projects a split deck onto one for the page to show,
and every value in it is read straight off the deck.

```php
echo strtoupper('executed, not trusted');
```

```text
EXECUTED, NOT TRUSTED
```

The PHP examples run out of process, with `MARKDOWN_PRESENTATION_ROOT` pointing at the
project root. The YAML blocks carrying a `path=` are compared byte for byte with the
file they name. `tests/Readme/examples.php` is the mechanism.

## Licence

MIT. See [LICENSE](./LICENSE).

[command-line]: https://markdown-office.github.io/command-line/basic/
[composer-patches]: https://github.com/cweagans/composer-patches
[mdoffice]: https://github.com/markdown-office/mdoffice
