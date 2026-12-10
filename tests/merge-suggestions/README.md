Run the merge suggestion regression checks from the repository root:

```sh
node tests/merge-suggestions/rendering.cjs
php tests/merge-suggestions/server.php
```

The checks execute the production renderer and selection handlers with a small DOM/jQuery fixture, without installing dependencies or creating WordPress data. They cover attribute-breakout and element-injection payloads, both merge modes, exact term-value preservation, hidden suggestions, selection toggles, and empty results. HTML parser calls fail the test. The PHP checks verify that entity-encoded names are decoded once for display and still resolve to the original terms, with or without slugs.
