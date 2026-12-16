Run from the repository root:

```sh
php tests/terms-display/selection.php
```

The isolated fixture executes the production selector with WordPress-style term filtering, ordering, query caching, and SQL clause hooks. It covers random selection across 1,700 candidates, exact minimum usage, limits, exclusions, hierarchy, timeframe pagination, and temporary-filter cleanup. It also verifies that non-random displays retain their existing final-result cache while random draws bypass it. It creates no WordPress data. Full-page caches can still reuse rendered clouds until they expire.
