# Contributing

Forum is developed backend-first and remains independent of host application models and frontend frameworks.

Before proposing a change, read the package design and specification documents. New behavior requires a focused failing test first; behavior-neutral refactors begin from a green suite.

Run the package checks with the Composer scripts:

```bash
composer test
composer lint
composer analyse
composer check
```

Changes must preserve the documented public contracts, explicit authorization boundary, scalar identity boundary and package layering.
