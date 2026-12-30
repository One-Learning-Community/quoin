# Equations

You can put mathematics in a document, and it works in the PDF, HTML, Word, and PowerPoint exports. You build a formula from a few pieces. Then you put it on its own line or inside a line of text. Each export writes it in its own native form. In a PDF, the letters and digits of an equation are real text you can select. In Word and PowerPoint, they're live equations that stay editable.

![The quadratic formula, typeset](/guide/equation-quadratic.png)

The formula above is one display equation:

```php
use Quoin\Equation;
use Phactorial\Math;

Equation::of('x', '=', Math::frac(
    Math::row('-b', '±', Math::sqrt(Math::sup('b', '2'), '-', '4ac')),
    '2a',
))->center();
```

The builder lives in the [Phactorial](https://one-learning-community.github.io/phactorial/) package (`phactorial/phactorial`), which `quoin/core` installs for you. Phactorial also works on its own, if you need formulas in web pages, email or Word files.

## Building a formula

`Phactorial\Math` has one method for each shape. Wherever a method takes a node, you can pass a plain string instead. The [rules below](#how-text-becomes-math) turn the string into nodes.

| Method | Builds |
|---|---|
| `Math::row(...$parts)` | Parts side by side. Strings and nodes mix freely. |
| `Math::frac($numerator, $denominator)` | A fraction. |
| `Math::sqrt(...$content)` | A square root. |
| `Math::root($radicand, $index)` | A root with an index, such as a cube root. |
| `Math::sup($base, $superscript)` | A superscript. |
| `Math::sub($base, $subscript)` | A subscript. |
| `Math::subSup($base, $subscript, $superscript)` | A subscript and a superscript on one base. |
| `Math::fenced($open, $close, ...$content)` | Content between delimiters, such as `(` and `)`. The delimiters stretch to fit what is inside. |
| `Math::matrix($rows, $fence, $align)` | Rows of cells in aligned columns inside a fence. |
| `Math::cases($rows)` | A left brace around left-aligned rows, for piecewise definitions. |
| `Math::text($text)` | Literal text, such as a word in a formula. It isn't split into symbols. |

```php
Math::subSup('x', 'i', '2');                            // x with i below and 2 above
Math::fenced('(', ')', Math::frac('a', 'b'));           // a tall pair of brackets
Math::row('f', Math::fenced('(', ')', 'x'), '=', Math::root('x', '3'));
Math::row(Math::text('speed'), '=', Math::text('distance'), '/', Math::text('time'));
```

### Matrices and cases

`Math::matrix()` takes a list of rows. Each row is a list of cells, and a cell is a string or a node. It has two more arguments:

- The fence is one of `paren` (the default), `bracket`, `brace`, `bar`, `doublebar` or `none`. It stretches to the height of the grid.
- `$align` is `center` (the default), `left` or `right`, and applies to every column. You can also pass a list with one value per column. If the list is short, its last value repeats.

`Math::cases()` is a left brace around columns that are all left-aligned. A grid sits on the same line as a neighboring `=`, centered on the math axis.

```php
Math::row('A', '=', Math::matrix([['1', '0'], ['0', '1']], 'bracket'));
Math::row('det', Math::matrix([['a', 'b'], ['c', 'd']], 'bar'), '=', 'ad − bc');
Math::row('|x|', '=', Math::cases([['x', Math::text('if x ≥ 0')], ['−x', Math::text('otherwise')]]));
```

If you pass no rows, or a row with no cells, you get an `InvalidArgumentException`. An unknown fence or alignment throws the same error.

In MathML input, `<mtable>` is read as the same grid. `columnalign`, `rowalign` and `displaystyle` are honored on the table. A lone opening bracket such as `{` before a table becomes a stretching fence.

Some MathML attributes aren't drawn: `rowlines`, `columnlines`, `frame`, `rowspacing`, `columnwidth`, `equalrows`, `equalcolumns`, `align`, `groupalign`, `rowspan`, `columnspan`, and `columnalign` and `rowalign` on rows and cells. Each one is reported as approximated, for example `math <mtable> (rowlines is not drawn)`. `columnspacing` is drawn, and it's only noted when its value can't be read.

In Word a grid is a live matrix (`m:m`).

### Limits, accents and bars

Large operators take their limits as optional arguments. `Math::sum()` and `Math::product()` take the lower limit and the upper limit. `Math::bigOp($operator, $under, $over)` does the same for any other operator.

Where the limits go depends on where the formula is. In a block equation they sit below and above the symbol. In a line of text they move beside the symbol as scripts, so the line doesn't grow. `Math::integral()` always keeps its limits beside the symbol.

```php
Math::row(Math::sum('n = 1', '∞'), Math::frac('1', Math::sup('n', '2')));
Math::row(Math::integral('0', '1'), 'x dx');
```

| Method | Builds |
|---|---|
| `Math::sum($under, $over)`, `Math::product($under, $over)`, `Math::integral($under, $over)` | A large operator with limits. Both limits are optional. |
| `Math::bigOp($operator, $under, $over)` | The same for any operator character. |
| `Math::under($base, $under)`, `Math::over($base, $over)`, `Math::underOver($base, $under, $over)` | Something below, above, or both above and below a base. |
| `Math::accent($base, $mark)` | A mark over a base. `$mark` is a combining character such as U+0302. |
| `Math::hat($base)`, `Math::tilde($base)`, `Math::vec($base)`, `Math::dot($base)` | The common accents. |
| `Math::overline($base)`, `Math::underline($base)` | A rule as wide as the base. |
| `Math::overbrace($base, $label)`, `Math::underbrace($base, $label)` | A brace stretched across the base, with an optional label on its far side. |
| `Math::binom($top, $bottom)` | A binomial coefficient: two lines between parentheses. |
| `Math::stack($top, $bottom)` | Two lines like a fraction, without the rule. |
| `Math::aligned($rows)` | Equations lined up on their alignment points, as in TeX's `aligned`. |
| `Math::middle($delimiter)` | A delimiter inside `Math::fenced()` that stretches with it, such as the bar in a set. |
| `Math::big($delimiter, $step)` | A delimiter at a fixed size step, 1 to 4 (`Math::BIG_SIZES`). |
| `Math::xarrow($arrow, $under, $over)` | An extensible arrow with optional labels below and above. |
| `Math::space($em)` | Horizontal space of that many ems. A negative value pulls the next item back. |
| `Math::phantom(...$content)` | Takes the size of its content and draws nothing. |
| `Math::styled($text, $variant)` | Text in a MathML `mathvariant`, such as `bold` or `double-struck`. |

```php
Math::row(Math::overline('x'), '=', Math::frac(Math::sum('i', 'n'), 'n'));
Math::underbrace(Math::row('a + b + c'), 'three terms');
Math::row(Math::binom('n', 'k'), '=', Math::frac('n!', Math::row('k!', '(n − k)!')));
Math::row(Math::styled('R', 'double-struck'), '∋', Math::styled('x', 'bold'));
```

```php
Math::aligned([['x + 2', '= 5'], ['x', '= 3']]);
Math::fenced('{', '}', 'x', Math::middle('|'), 'x > 0');
Math::row(Math::big('(', 2), 'a + b', Math::big(')', 2));
Math::xarrow('→', over: Math::text('heat'), under: Math::text('catalyst'));
```

A few notes on these:

- In `aligned()`, cells alternate between right-aligned and left-aligned. So the second cell of each row starts at the alignment point (`= 5`). There's no gap inside a pair, and two em separate one pair from the next.
- In Word, `aligned()` is written as a native equation array.
- An arrow made with `xarrow()` is at least as long as KaTeX draws it, and it reaches past its labels.

`styled()` accepts these variants: `normal`, `bold`, `italic`, `bold-italic`, `double-struck`, `script`, `bold-script`, `fraktur`, `bold-fraktur`, `sans-serif`, `bold-sans-serif`, `sans-serif-italic`, `sans-serif-bold-italic` and `monospace`. An unknown variant, or empty text, throws `InvalidArgumentException`.

## A block equation

`Equation::of(...$parts)` takes strings and nodes, like `Math::row()`. The equation sits on a line of its own, in display style. That means fractions and scripts are drawn large. The equation takes the size and color of the text around it.

- It uses the theme's `equation` style, which by default is a bottom margin of 6 pt. You can change that style, or style the equation itself, like any other box.
- It follows text alignment. Use `->center()` or `->right()` in PHP, or `text-align="center"` in Blade. The default is left.
- It never splits across pages.
- If it's wider than its box, it overflows, like a word that's too long. It doesn't wrap.

```blade
<x-doc::equation math="E = m c²" />
<x-doc::equation :math="$node" text-align="center" />
```

`math` takes a string, or a node you built with `Math` in PHP and passed to the view. If the string starts with `<math`, it's read as [MathML](#mathml-input) instead. To write TeX, use the `tex` attribute (see [TeX input](#tex-input)).

## An equation in a line of text

`Span::math(...$parts)` puts a formula inside running text. It's set in a compact style, with scripts and fractions at the size of the line, and it sits on the line's baseline. If the formula is tall, the line grows to fit it. The formula never breaks across lines.

```php
use Quoin\{Span, Text};
use Phactorial\Math;

Text::spans(
    Span::text('The fitted slope was '),
    Span::math(Math::sub('β', '1'), '=', '−0.04'),
    Span::text(' per centimeter.'),
);
```

In Blade, `<x-doc::math>` inside a text tag is the inline form:

```blade
<x-doc::p>
    A circle of radius <x-doc::math math="r" /> has area <x-doc::math math="π r²" />.
</x-doc::p>
```

The tag you use and where you put it both matter:

- Outside a text tag, `<x-doc::math>` is the same as `<x-doc::equation>`, which is a block equation.
- A block `<x-doc::equation>` inside a text tag throws.
- An inline `<x-doc::math>` takes no style attributes. Set the size and color on the text around it.
- Inside a raw inline HTML tag such as `<b>` or `<a>`, `<x-doc::math>` throws an error that names it. This happens because Blade hands the tag's two halves to the markup parser separately. Put the equation beside the tag instead.

## How text becomes math

When you pass a string, it's split into pieces, one per symbol. These are the rules:

- A letter becomes a math italic variable, so `x` is drawn as 𝑥.
- A run of digits, with an optional decimal point, becomes a number. `3.14` is one number.
- These function names are drawn upright: `sin`, `cos`, `tan`, `cot`, `sec`, `csc`, `sinh`, `cosh`, `tanh`, `arcsin`, `arccos`, `arctan`, `log`, `ln`, `exp`, `lim`, `max`, `min` and `det`.
- A function name only counts when it's a whole run of letters. `sin x`, `sin(x)` and `sinθ` are an upright "sin" followed by the next symbol. The letters of `cost` or `minutes` stay separate variables.
- A run is made of letters from one alphabet. `sinθ` splits where the Latin letters end and the Greek one begins. But `sinx` is four italic letters, so write `sin x`. For words in a formula, use `Math::text()`.
- Whitespace is dropped. The spacing around an operator comes from the MathML Core operator dictionary, which is the same table browsers use. So `a+b` and `a + b` come out the same.
- A leading `−` or `±` is a sign, and gets no space after it. "Leading" means at the start of a formula or after another operator. `Math::row('-b')` is a negative `b`.
- An ASCII hyphen `-` is drawn as a true minus sign, `−`.
- Two vertical bars `|` pair up as opening and closing, so `|x|` is an absolute value.
- Unicode superscript and subscript characters become real scripts on what comes before them.

Those last ones, the Unicode scripts, have a few rules of their own. Some examples first:

- `x²` is `Math::sup('x', '2')`.
- `x₁²` has both a subscript and a superscript.
- `x⁻¹` is x to the −1.
- `e⁻ˣ` has a letter in the exponent.
- `aₙ₊₁` is a with the subscript n+1.
- `(a+b)²` raises the whole group in parentheses.

The characters that count are the digits, `+ − = ( )`, and these letters:

- Superscript: `ᵃ ᵇ ᶜ ᵈ ᵉ ᶠ ᵍ ʰ ⁱ ʲ ᵏ ˡ ᵐ ⁿ ᵒ ᵖ ʳ ˢ ᵗ ᵘ ᵛ ʷ ˣ ʸ ᶻ`.
- Subscript: `ₐ ₑ ₕ ᵢ ⱼ ₖ ₗ ₘ ₙ ₒ ₚ ᵣ ₛ ₜ ᵤ ᵥ ₓ`.

What a script attaches to:

- After `|` or `‖`, the script goes on the whole pair. `|x|²` squares the absolute value.
- After a prime `′` or `″`, it goes on the symbol and its primes. `f′²` is (f′)².
- A script also attaches across the arguments of `Math::row()`. `Math::row(Math::frac('a', 'b'), '²')` squares the fraction.
- In a run, one superscript and one subscript attach, in either order. A kind that comes round again stays a plain character, like the `³` in `x²₁³`.
- A script with nothing before it stays the character, as in `² = 4` or `² ³`.

These scripts are sized and placed like any other script. Screen readers read them as powers, and in Word you can edit them as scripts.

## MathML input

Formulas often arrive as MathML. They might come from an equation editor, a Word equation, a question bank or a page someone wrote by hand. MathML is read into the same formula the builder makes, so it's set, exported and edited like any other. There are three ways to bring it in.

**Rich text.** [`Markup::html()`](./rich-text.md) finds formulas in the HTML it converts. A `<math display="block">` becomes an equation on its own line, in display style. Any other `<math>` is a formula inside the line, in text style. Word's `<mml:math>` prefix works too.

MathType and Wiris store a formula in two ways, and both are read:

- `<img class="Wirisformula" data-mathml="…">` is read as a formula, from the MathML in the `data-mathml` attribute. The picture itself is ignored.
- The text form, `«math…«/math»`, is read as a formula wherever it appears in a text run. Inside `<code>` or `<pre>` it stays literal text.

```php
use Quoin\Markup\Markup;

Markup::html('<p>The mean is <math><mover><mi>x</mi><mo>¯</mo></mover></math>.</p>
    <math display="block"><mfrac><mn>1</mn><mn>2</mn></mfrac></math>');
```

The formulas that editors produce were tested against MathType and Wiris (with markup captured from its own test suite), Word-style `mml:` markup, MathLive, and the output of CKEditor and TinyMCE with MathType. The MathLive, CKEditor, TinyMCE and Word cases are reproduced from the editors' documentation and source. They weren't captured from a running editor.

**In PHP.** `Math::mathml($string)` returns a node you can use anywhere a node goes: in `Equation::of()`, `Span::math()` or `Math::row()`. It takes a string or a `Dom\Element`, and it never throws. It reads MathML with or without the `mml:` prefix, and in the Wiris text form.

```php
use Quoin\Equation;
use Phactorial\Math;

Equation::of(Math::mathml('<math><msqrt><mi>x</mi></msqrt></math>'))->center();
```

**In Blade.** A `math` string that starts with `<math`, `<mml:math` or `«math` is MathML:

```blade
<x-doc::equation math='<math><mfrac><mn>1</mn><mn>2</mn></mfrac></math>' />
<x-doc::p>Half is <x-doc::math :math="$mathml" />.</x-doc::p>
```

How entities are handled depends on how you write the attribute:

- A literal `math` attribute that holds MathML (it starts with `<math`, `<mml:math` or `«math`) keeps its entities. `&lt;` and `&amp;` inside `<mtext>` stay text.
- Any other literal attribute is entity-decoded before it's read. So are bound values that Blade has escaped.
- A formula passed bound, as `:math="$mathml"`, arrives untouched.

### What a formula takes from its text

A formula read from MathML takes its color, size, background and link from the text around it. It doesn't take the text's underline, strike-through, bold or italic. Letters are math italic and digits are upright, as in any other equation.

A `mathcolor` in the MathML colors its part of the formula in place of the text color. See [Color inside a formula](#color-inside-a-formula). The size and background attributes (`mathsize`, `mathbackground`) are ignored.

### What is approximated or dropped

Not all of MathML has a counterpart yet. The reader draws what it can and records a note. You get one note per element name and reason in a formula, so three `<menclose>` give one note. There are two kinds of note:

- **Approximated.** The content is drawn, but not as the source meant. `<menclose>` and elements the reader doesn't know are drawn as their contents. `<mmultiscripts>` with more than one script pair on a side keeps only the first pair. `<maction>` is drawn as its first choice. A table (`<mtable>`) is drawn as a grid and isn't reported, unless it uses an attribute that isn't drawn (see [Matrices and cases](#matrices-and-cases)).
- **Dropped.** The content is not drawn. This covers images and other media inside a formula. It also covers content that an HTML tag pushed out of a `<math>` element, which happens when the markup isn't well-formed XML.

`Math::mathml()` never expands entities. MathML that carries a DOCTYPE, in any encoding, is read the way HTML would read it, so an entity declaration in it does nothing.

**Limits.** A formula read from MathML has these limits:

- The MathML string is cut off at 1 MB.
- A formula keeps at most 16,384 characters of text across its tokens. That's as much as 16 KB of TeX could draw.
- A formula reads at most 32,768 elements. Table rows and cells count.
- Nesting deeper than 256 levels is drawn as flat text.

A formula that hits a limit is drawn as far as it got, and gets an approximated note, `math (formula too large; the rest is dropped)`. It never throws.

The notes reach the [`onWarning`](./rich-text.md#conversion-warnings) callback as the document is exported. A formula with approximated parts exports normally in strict mode. A formula with dropped parts makes strict mode fail, like any other content an output can't draw.

```php
use Quoin\Export\PdfOptions;

$document->toPdf(new PdfOptions(onWarning: fn (string $message) => error_log($message)));
// pdf: approximated math <menclose> (drawn as its contents) at …
```

To read the notes yourself, call `Math::notes($node)`. It returns a list of `MathNote`. Each one has a `level`, the `element` name, a `reason` and where it was found. [Input](https://one-learning-community.github.io/phactorial/input.html#notes) describes the readers in full.

## TeX input

Math-mode LaTeX is read into the same formula the builder makes. Anything that can't be drawn is reported, and the reader never throws.

**In PHP.** `Math::tex($string)` returns a node you can use anywhere a node goes.

```php
use Quoin\Equation;
use Phactorial\Math;
use Quoin\Span;

Equation::of(Math::tex('x = \frac{-b \pm \sqrt{b^2 - 4ac}}{2a}'))->center();
Span::math(Math::tex('\alpha + \beta'));
```

**In Blade.** Use the `tex` attribute on `<x-doc::equation>` and `<x-doc::math>`. Give either `math` or `tex`, never both.

```blade
<x-doc::equation tex="\int_0^1 x^2 \, dx = \frac{1}{3}" />
<x-doc::p>The mean is <x-doc::math tex="\bar{x}" />.</x-doc::p>
```

Blade and TeX both give special meaning to some of the same characters, so there are a few things to watch for:

- **Entities.** A static Blade attribute is read with HTML rules, so `&lt;` and `&amp;` are decoded before the TeX is read.
- **Double braces.** Blade treats `{{` as the start of an echo, and TeX uses it for nested groups such as `\frac{{a}}{b}`. Bind the string instead, `:tex="'\frac{{a}}{b}'"`, or pass a variable.
- **Line breaks.** In any `tex` attribute, static or bound, Blade turns the value into a PHP string. So TeX's `\\` line break must be written `\\\\`, or the TeX passed in a PHP variable (`:tex="$formula"`).
- **Quotes on a static attribute.** `tex="…"` and `tex='…'` make no difference.
- **Quotes in a bound attribute.** The expression is PHP, so never write the TeX in a double-quoted PHP string (`:tex='"\frac{a}{b}"'`). PHP turns `\f`, `\n`, `\t`, `\v`, `\r` and `\e` into control characters, and the formula is silently garbled. A double-quoted string also interpolates `$` variables, so a `$x` in the TeX would be replaced. Use single quotes, `:tex="'…'"`.

```blade
<x-doc::equation tex="\begin{aligned}a &= b \\\\ c &= d\end{aligned}" />
```

**What it reads.** The input is math mode, with or without a `$…$`, `$$…$$`, `\(…\)` or `\[…\]` wrapper.

Some input asks for display style: `$$…$$`, `\[…\]`, a top-level `\displaystyle`, and display environments such as `align`, `gather` and `equation`. `aligned` doesn't, because it's used inside a formula. A block equation is always in display style.

The reader supports what [KaTeX supports](https://katex.org/docs/supported.html) for math:

- Fractions, roots and scripts.
- `\left`, `\right` and `\middle`, and the `\big` sizes.
- Accents, braces and extensible arrows.
- Large operators with limits.
- Font and text commands, and spacing.
- The environments `matrix` (and its bracketed variants), `array`, `cases`, `aligned`, `align`, `gathered` and `gather`.

Macros work too: `\newcommand`, `\renewcommand`, `\providecommand`, `\def` and `\DeclareMathOperator`. Each is scoped to the group it's in.

**Chemistry.** `\ce{…}` and `\pu{…}` read mhchem chemistry and units, for example `\ce{2H2 + O2 -> 2H2O}` and `\pu{25 kJ/mol}`. [Phactorial's input page](https://one-learning-community.github.io/phactorial/input.html#chemistry) lists the subset that's supported. The TeX writer writes them back as they were read, so the TeX needs mhchem wherever it goes next.

**Limits.** A formula read from TeX has these limits:

- The formula is cut off at 16 KB.
- Nesting deeper than 256 levels is cut off. Past that limit, the rest is drawn as its TeX source text.
- Macro expansion may not grow a formula past what 16 KB of raw TeX could. It's also capped at 10,000 expansions.
- A formula's environments have at most 10,000 cells between them.
- A stretched delimiter or arrow is never longer than 100 em.

A formula that hits a limit is drawn as far as it got, and reports it.

Xdebug can lower the nesting limit. Under its develop mode, which is its default, the call stack is limited too (`xdebug.max_nesting_level`, 512). The nesting limit is lowered to fit, so deep nesting gets the nesting note sooner. To get the full 256 levels, raise `xdebug.max_nesting_level` to 4096 or turn develop mode off.

**Reading the notes.** `TexReader::read($tex)` returns three things: the formula, whether it asked for display style, and the notes. The notes are in the same form as for MathML. See [What is approximated or dropped](#what-is-approximated-or-dropped) for how they reach `onWarning`.

```php
use Phactorial\Tex\TexReader;

$result = TexReader::read('\boxed{x}');
$result->notes();   // approximated: \boxed (the box is not drawn)
```

**TeX out.** `TexWriter::write($node)` writes any formula as standard TeX that KaTeX accepts. So a formula read from MathML can go back out as TeX, and reading that TeX gives the same formula again.

Not everything survives exactly. Where MathML carries a detail that TeX has no word for, the detail is dropped and the nearest TeX is written. Colors are drawn and written back. Boxes, strike-throughs and `\tag` that were read from TeX are written back, though they aren't drawn.

## Color inside a formula

`\color`, `\textcolor` and MathML `mathcolor` color part of a formula. The rest of the formula takes the text color. The colored part keeps the text color's opacity.

```php
Equation::of(Math::tex('a + \\textcolor{blue}{\\frac{b}{c}}'))->color(Color::hex('#334155'));
```

Each export carries the color in its own way. The PDF draws the letters, rules and stretched delimiters in that color. Word equations carry it on their runs and on fraction bars, radicals and brackets. The HTML export writes it as `mathcolor`.

## The math font

Equations are set in a math font. STIX Two Math is bundled and used by default. You can use another one, such as Latin Modern Math for the LaTeX look (see the [recipe](https://one-learning-community.github.io/phactorial/recipes.html#the-latex-look)). Point the font set at the file:

```php
use Quoin\Export\PdfOptions;
use Quoin\Text\FontSet;

$fonts = (new FontSet())->withMathFont('/fonts/MyMath-Regular.ttf');
$document->toPdf(new PdfOptions(fonts: $fonts));
```

In Laravel, set `math_font` in `config/quoin.php` to the file's path, or leave it `null` for the bundled font.

The font must be an OpenType math font with a `MATH` table. Its outlines can be TrueType (`.ttf`) or CFF (`.otf`), so Latin Modern Math works.

These fonts are rejected with `Phactorial\Exception\UnsupportedFont`, which names the file and the reason:

- A CFF2 (variable) font.
- A CID-keyed CFF font.
- A CFF font whose `FontMatrix` disagrees with its units per em.
- A font collection.
- A font without a `MATH` table.

A PDF embeds a CFF font whole, which adds a few hundred KB for a large font. See [Fonts](./fonts.md#the-math-font).

The font you choose applies to the PDF and HTML exports. Word and PowerPoint equations always use Cambria Math.

If the math font has no glyph for a character, such as a CJK ideograph or an emoji, the character is drawn with the document's [fallback fonts](./fonts.md#fallback-fonts).

## In each output

**PDF.** Letters and digits are real text in the math font, so you can select and search them. Copying them gives the math italic characters (𝑥, not x), because that's what the font's glyphs stand for. Delimiters and radicals that stretch to fit are assembled from glyph pieces and drawn as shapes. Fraction bars are rules. In a table of contents and in the PDF outline, a heading that holds a formula is listed in a linear text form.

In a [tagged PDF](./accessibility.md) each equation is a Formula element. Its alternative text is the formula's linear text, which is the same form the outline uses. You can set other words with `alt()` on the `Equation` or on the `Span::math()` span, or with `alt` on the Blade tag. A blank `alt('')` (`alt=""` in Blade) marks the formula as decorative. It becomes an artifact, with no Formula element.

**Word.** Equations are live Word equations (OMML), always in Cambria Math. A block equation is a paragraph of its own, with its alignment written out. An inline one sits among the runs of its line. Either way, a reader can click into it and edit it. See [Word export](./word-export.md#equations-in-word) for what the editors do with them.

**PowerPoint.** Equations are PowerPoint equations you can click into and edit, in Cambria Math. Programs that can't show them get a picture, or text for an inline one.

**HTML.** Equations are written as MathML Core, `<math display="block">` or `<math display="inline">`, and the browser lays them out. Which math font the browser uses depends on the [font mode](./web-fonts.md):

- With `none`, the default, the browser uses its own math font.
- `embed` embeds STIX Two Math.
- `link` links to it.
- `sources` embeds it as a `data:` URI.

Block equations are placed with margins. An equation with its own alt text writes it as `alttext`. A decorative one is `aria-hidden="true"`.

## Not yet

- Table lines and spanning cells in matrices (`rowlines`, `columnlines`, `rowspan` and the like), and `\hline` and column rules in TeX `array`.
- Boxes around parts of a formula (`\boxed`, `\fbox`, `\cancel`, `<menclose>`), and equation numbers (`\tag`).
- TeX found inside HTML or text. A TeX string you pass in is read, but rich text isn't scanned for `$…$`. Convert the formula first with `Math::tex()`.
- Commutative diagrams (`CD`) and TeX commands that define environments, such as `\newenvironment`.
- A few more TeX constructs, each of which is noted: `\tensor`, `\mathchoice`, `\scriptstyle` and `\scriptscriptstyle` (drawn in text style), `p{…}` and `@{…}` columns in `array`, and `smallmatrix` (drawn at normal size).
