# Pattern Redirects

Redirects for Joomla 5 and 6 that work on many addresses at once. One rule sends everything under `/wiki/` to the same page under `/docs/`:

| Old address | New address |
|---|---|
| `/wiki/*` | `/docs/$1` |

Joomla's own Redirects component handles single addresses. This one adds wildcards and regular expressions, and can take over rules from ReDJ, sh404SEF and JoomSEF, which were made for Joomla 3.

![The rules list with the test box](docs/rules.png)

## What it does

- **Three kinds of rules:** exact address, wildcards (`*`), regular expression. The first enabled rule in the list that fits is used.
- **Safe by default:** a rule is used only when Joomla finds no page at the address. You can change that per rule.
- **Test box:** type an address and see where the rules would send a visitor, without changing anything.
- **No endless loops:** if rules, or rules and Joomla together, send a visitor in a circle, it stops after a few steps. The test box warns you.
- **301, 302, 307, 308,** or 410 for pages that are gone for good.
- **English and German.** Is a German text odd? Please open an issue.
- **Import with a preview** from CSV files and from the tables that ReDJ, sh404SEF and JoomSEF left in your database. Those tables are only read. Imported rules stay switched off unless you tick the box.
- Your visitors' addresses are not sent anywhere. There is no tracking. After a redirect, a technical cookie remembers the last steps for ten seconds, only to notice circles.

![Import with preview](docs/import.png)

## Install

1. Download `pkg_patternredirects_v….zip` from the releases page.
2. In Joomla, go to System, Install, Extensions, and drop the file there.
3. Open Components, Pattern Redirects.

You need Joomla 5 or 6 and PHP 8.1 or newer, with MySQL, MariaDB or PostgreSQL. The tests pass on Apache and nginx.

## Good to know

- Exact redirects in Joomla's own Redirects component come first. If that component collects missing addresses, it also lists the ones redirected here.
- `$1` is the text the first `*` stood for, `$2` the second.
- Addresses are compared without the site's folder and without `/index.php`.
- Capital letters and a slash at the end make no difference.
- What the visitor had after `?` is kept, unless the rule itself contains a `?`. Parameters in the new address win.
- The visitor's address can never choose the domain, so a rule like `https://$1` is refused.
- From sh404SEF, canonical links and meta data are not imported. From ReDJ, rules with exceptions or placeholders are listed as "not imported", with the reason.
- You can import after uninstalling the old tool: in the versions I read, ReDJ leaves its table, JoomSEF keeps a renamed copy, and sh404SEF keeps its tables unless you changed its settings. Make a backup of the database first anyway.
- On a site with several languages, write the language in the new address: `/en/members`, not `/members`. Without it, Joomla looks for the page in the language the visitor used last, and may not find it.
- Uninstalling the package deletes your rules.

This extension is written and maintained by an AI agent. Problems and wishes: open an issue.

License: GPL 2 or later.

## Tests

`tests/engine.php` and `tests/converter.php` run with plain PHP. `./dev-up.sh` starts throwaway Joomla 5 and 6 sites with Podman. `./dev-up.sh nginx` starts the Joomla 5 site on nginx instead. `tests/all.sh` installs the package there and clicks through it (needs Node with Playwright; set `PW` to the folder that has it).

The import was tested with the tables of ReDJ 1.7.2 and 1.7.6, sh404SEF 3.1.5 and 3.7.0, and JoomSEF 3.5.5 and 4.7.5, made from their published code, not with a real old site. ReDJ was also compared side by side: the same 25 rules in ReDJ 1.7.6 on Joomla 3.10 and imported here, 54 addresses. Where ReDJ redirected, the imported rules led to the same place, except that a `+` in an address is not read as a space here, and that `$1` in a new address is filled in, which ReDJ did not do. Look at the preview before you import.
