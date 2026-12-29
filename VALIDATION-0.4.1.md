# Version 0.4.1 validation

December 29, 2026. Local WordPress 7.2 (separate clean installation), PHP 8.4.26 and PHP 8.1.34, Chrome.

- PHP assertions passed on both PHP versions: 24, 45, 35 and 30 (new, tests/test-v041.php).
- 14 JavaScript tests passed.
- Browser clicks on PHP 8.4 with the release ZIP installed through Upload Plugin: 23 workspace checks, 18 block editor checks and 11 media checks passed. The same scenarios ran on PHP 8.1 before the final HTML permission fix and wording change.
- Activation, deactivation, deletion, rejected requests without a nonce or login, direct file access and HTML in titles: checked in the browser.
- Plugin Check 2.2.0 static checks: 0 errors, 0 warnings. The admin screen run, with all categories, ended with "No errors found", but one of its requests returned HTTP 400, so its runtime checks are not confirmed.
- After the final spacing change in the stylesheet, the PHP and JavaScript tests, the browser checks on PHP 8.4 and the Plugin Check static checks were run again on the files from the final ZIP, with the same results. The Plugin Check admin screen run was not repeated.
- The defects fixed in this version were reproduced first, except the HTML permission case, which an independent review reproduced.

Not tested: WordPress 6.5 to 7.1 with this version, the Classic Editor plugin, multisite, Linux hosting, Safari and Firefox.

Known limits left unchanged: text after an unescaped "less than" sign is treated as a tag up to the next "greater than" sign. A HEIC source file kept beside a converted image is not scanned.
