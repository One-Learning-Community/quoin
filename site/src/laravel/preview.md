# Preview routes

A preview route renders a document with sample data at a fixed URL. Refresh the browser to see your latest change.

Register each view with a closure that returns its data, in a service provider:

```php
use Quoin\Laravel\Facades\Quoin;

Quoin::preview('pdf.invoice', fn () => ['invoice' => Invoice::factory()->make()]);
```

Then set `QUOIN_PREVIEW=true` in `.env`.

| Route | What it shows |
|---|---|
| `GET /_quoin` | a list of the registered views |
| `GET /_quoin/{view}` | one view, as a PDF in the browser |
| `GET /_quoin/{view}?format=html` | the same view as HTML |
| `GET /_quoin/{view}?format=docx` | the same view as a Word file. Needs `quoin/docx`; without it, a 404 that gives the install command |
| `GET /_quoin/{view}?format=pptx` | the same view as a PowerPoint file. Needs `quoin/pptx`, in the same way |

Any other `format` is a 404.

The routes exist only in the `local` environment, whatever the setting says. To change the URL prefix, set `preview.path`.
