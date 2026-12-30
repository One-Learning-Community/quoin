# Tables

A table has a list of column widths, an optional header and the body rows. When a table runs past the end of a page, it breaks between rows and repeats the header at the top of the next page. A row is only split when it's taller than a whole page, or when a cell in it has a [page break](./pages.md#controlling-page-breaks).

::: code-tabs#style
@tab Blade
```blade
<x-doc::table columns="1fr 1in 1.25in">
  <x-doc::thead>
    <x-doc::tr background="slate-100">
      <x-doc::th>Name</x-doc::th>
      <x-doc::th align="right">Qty</x-doc::th>
      <x-doc::th align="right">Price</x-doc::th>
    </x-doc::tr>
  </x-doc::thead>
  @foreach ($rows as [$name, $qty, $price])
    <x-doc::tr border-width="0 0 0.5pt 0" border-color="slate-200">
      <x-doc::td>{{ $name }}</x-doc::td>
      <x-doc::td align="right">{{ $qty }}</x-doc::td>
      <x-doc::td align="right">{{ $price }}</x-doc::td>
    </x-doc::tr>
  @endforeach
</x-doc::table>
```
@tab PHP
```php
use Quoin\{Document, Page, Table, TableRow, Text};
use function Quoin\in;

$rows = [];
for ($i = 1; $i <= 120; $i++) {
    $rows[] = ["Item $i", $i * 3, number_format($i * 12.5, 2)];
}

$table = Table::make()
    ->columns('1fr 1in 1.25in')
    ->headerRow(TableRow::make(
        Text::make('Name')->bold(),
        Text::make('Qty')->bold()->right(),
        Text::make('Price')->bold()->right(),
    )->background('slate-100'))
    ->rows($rows, fn (array $r) => [$r[0], Text::make((string) $r[1])->right(), Text::make($r[2])->right()]);

$document = Document::make(Page::letter()->margin(in(0.75))->body($table));
```
:::

## Column widths

`columns` is a list of widths separated by spaces, with one entry per column. Each entry can be:

- a length in any unit (`1in`, `2.5cm`, `40mm`, `120pt`)
- a percentage (`20%`)
- `auto`
- a fraction (`1fr`)

Fractions share the width that's left after the other columns, as they do in CSS grid. `'1in 1fr 2.5cm'` is a valid list.

### Filling the width

An auto column takes only the width its content needs, so a table of short cells ends well before the right margin. In PHP, `->fillWidth()` shares the leftover width among the auto columns. Each one gets a share in proportion to how wide its content wants to be, or an even share when none of them has any content. It does nothing when an `fr` column already takes the rest. Tables that come from `Markup::html()` fill the width this way.

```php
$table = Table::make()->columns('auto auto auto')->fillWidth()->row('Mon', 'Tue', 'Wed');
```

### Tables wider than their box

Sometimes the columns don't fit even at their narrowest. A column's narrowest width is the longest word in it, or the longest piece between hyphens and slashes. When that happens, the widest `auto` and `fr` columns give way first. They're narrowed to a shared width so the table fits, and long words in them break across lines. Narrow columns keep their width.

A column never gets narrower than its content can go. That limit is its cell padding plus its widest letter, or the full width of a fixed-width box, or the narrowest columns of a nested table. Images, SVGs and PDF pages scale down.

The shrinking is reported as an approximation through `onWarning`, and the message says how much more room the table needed. If you want to keep words whole, use smaller text or less cell padding. Word export uses the same shrunk column widths.

Length columns (`1in`) keep the width you gave them. If they still don't fit, or the narrowest widths left after shrinking don't fit, the table can't fit its box. A `LayoutOverflow` is thrown, or in clip mode the table is drawn too wide with a warning. See [Content that doesn't fit](/guide/pages.md#content-that-doesn-t-fit).

Tables from `Markup::html()` are more forgiving. They shrink their length columns too, and a markup table that's too wide for its page overflows with a note instead of throwing.

A table inside a `Row` is narrowed to the space its row gives it, with the same note. If it still can't fit, it throws `LayoutOverflow` like a table in a column does. Word export reports it as a note instead.

## Cells

A cell can hold any content: a column with two lines, an image or a badge. Use `colspan` to make a cell span several columns and `rowspan` to make it span several rows. `<x-doc::th>` is a header cell with bold text.

A cell's `height` or `min-height` sets the least height of its row. That's how you leave blank rows to write in. A cell that spans several rows shares that height among them. A `height` or `min-height` on the row itself does the same for the whole row, as in a browser. You write it as `TableRow::make('a', 'b')->minHeight(pt(40))` or `<x-doc::tr min-height="40pt">`. When several of these apply, the tallest wins.

Rows grow when their content needs more room. A row taller than the page is cut down to the room left on its page.

In Blade, `align` on `<x-doc::th>` and `<x-doc::td>` sets the text alignment of a cell. In PHP, call `textAlign()` on the `TableCell`, for example `TableCell::make('42')->textAlign('right')`.

In Blade, `<x-doc::thead>` goes first. For a single header row, put the cells straight inside it. For more than one, put `<x-doc::tr>` rows inside it. In PHP, `headerRow()` adds a header row, and `bodyRow()` or `rows()` add body rows.

## Spanning rows

`rowspan` extends a cell into the rows below. Those rows leave a gap in the spanned column, so you only write the cells that remain, as in HTML. You can combine `colspan` and `rowspan` on one cell. In PHP, `TableCell::colsSpanned()` and `rowsSpanned()` return the spans.

A span that goes too far is clamped:

- A `rowspan` that runs past the end of its section is clamped, and so is a `colspan` that runs into a `rowspan` from above. The table warns once.
- A `colspan` is also clamped at column 1000, with one note in PDF, HTML and Word. That way a mistyped value can't make a table with millions of cells.
- Word shows at most 63 columns in a table, so a table with more is noted in Word export.

::: code-tabs#style
@tab Blade
```blade
<x-doc::table columns="0.75in 1fr 1fr">
  <x-doc::thead>
    <x-doc::th>Time</x-doc::th>
    <x-doc::th>Mon</x-doc::th>
    <x-doc::th>Tue</x-doc::th>
  </x-doc::thead>
  <x-doc::tr>
    <x-doc::td>9:00</x-doc::td>
    <x-doc::td rowspan="2" background="amber-100">Workshop</x-doc::td>
    <x-doc::td>Reading</x-doc::td>
  </x-doc::tr>
  <x-doc::tr>
    <x-doc::td>10:00</x-doc::td>
    <x-doc::td>Writing</x-doc::td>
  </x-doc::tr>
  <x-doc::tr>
    <x-doc::td>11:00</x-doc::td>
    <x-doc::td colspan="2">Lunch</x-doc::td>
  </x-doc::tr>
</x-doc::table>
```
@tab PHP
```php
use Quoin\{Table, TableCell};

$table = Table::make()
    ->columns('0.75in 1fr 1fr')
    ->head('Time', 'Mon', 'Tue')
    ->row('9:00', TableCell::make('Workshop')->rowspan(2)->background('amber-100'), 'Reading')
    ->row('10:00', 'Writing')
    ->row('11:00', TableCell::make('Lunch')->colspan(2));
```
:::

The rows a cell spans stay together on a page. A group of rows is only split across pages when it's taller than a whole page. When that happens, the spanning cell continues on the next page under the repeated header.

## Showing the header only once

To show the header on the first page only, use `repeat-header="false"` in Blade or `->repeatHeader(false)` in PHP.

A header can be so tall that the next row can't fit even its first line below it. In that case the header gives way. A repeated header is left out on that page. On the first page, the header stands alone and the rows start on the next page. Both are reported as warnings.
