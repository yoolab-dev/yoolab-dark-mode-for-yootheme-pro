# Mutation testing

The unit tests and the code have one author, so a green suite says little by itself. This check asks the other
question: **when the code is wrong, does a test fail?**

Pest changes one detail of the code at a time (a *mutant*: `>` becomes `>=`, a call is removed, a `return` comes too
early) and runs the tests that execute that line. A mutant no test notices *survived*: the suite would let that wrong
answer through. The **score** is the share of mutants that were noticed. Code that no test runs counts against it.

## Run it

```bash
composer mutate                                                            # everything, about two minutes on 8 cores
tests/mutation/run.sh --path=modules/darkmode/src/ColorRemap.php --min=0   # one class, while you write its tests
tests/mutation/run.sh --id=01612b013a4aa10d                                # one mutant again, by the id printed with it
```

It needs PHP with a coverage driver (pcov). Where PHP has none, the script starts itself again in a PHP 8.4 container
(`Dockerfile`, built on first use on top of the lab's WordPress image). The container gets a copy of the repo, no
network and no privileges: a mutant is this plugin with a fault put in, and one of them can write or delete files. CI
installs pcov itself (job *Mutation tests*) and needs no container.

Mutated: `modules/darkmode/src` (the core: colours, styles, the store, the switch) and
`modules/darkmode-wordpress/src/Updates.php` (the update notice). The adapters are tested in browsers (`tests/e2e/`),
not here. A new path goes into `paths` in `settings` **and** into `<source>` in `phpunit.xml`; without the second,
every mutant in it counts as not covered.

## The number

`min` in `settings` (beside `run.sh`) is the lowest score a run may have; below it the command fails. It only moves up:
raise it when the score has risen by a whole percent.

| Run | Mutants | Noticed | Survived | Not covered | Score |
|---|---|---|---|---|---|
| 2026-12-31, first | 3208 | 2144 | 568 | 496 | 66.83 % |
| 2026-12-31, with tests for the capture routes, the store's files, the colour maths, the diff and the switch | 3208 | 2786 | 286 | 136 | 86.85 % |
| 2026-12-31, with the surfaces of the contrast check in a class of their own (`Surfaces`) and the see-through text of a generated scheme (`SeeThroughText`) | 3502 | 3080 | 286 | 136 | 87.95 % |
| 2026-12-31, with the see-through text measured as a screen shows it, and the generation of a generated scheme (`State`, `SheetStore`, the panel's data) | 3547 | 3118 | 291 | 138 | 87.91 % |

"Noticed" includes the mutants that made a test run forever and were stopped (18, then 26, then 34, then 35).

The first run found three classes no unit test ran at all: the routes that take a posted style (`CustomizerCapture`),
the table of the contrast check (`ContrastView`) and the listener that puts the sheets into the page (`LoadHead`).

## When the score falls

A change came in without a test that would notice it going wrong.

1. Read the list above the score: every survivor has its file and line, the change that was made, and an id.
2. For each one in the code you changed, write the test that fails with that change. Compare whole results (`toBe`):
   most survivors of the first run passed a `toContain`, which lets output through that is wrong beside the match.
3. A mutant that no input can tell from the code is *equivalent*. Add it to the groups below, with the reason.
4. Never lower `min` to get a push through. If the score fell because code was removed, say so in the commit.

For the colour maths, take the expected value from somewhere else than this code: the WCAG formula worked out by hand,
or the published OKLCH of a known colour. A value copied from the code's own output proves only that it has not changed.

## Survivors that stay

**Not covered, 136** (138 in the fourth run). 122 are on lines PHP does not execute: constants and property defaults
(the labels and icons of the switch, the header positions, the list of colour properties, the size limits, the log
levels; in the fourth run 2 more, the generation of the generator, `SheetStore::GENERATION`). Pest reports a mutant
there as not covered whatever the tests do; what they hold is tested through the code that reads them (every label in
seven languages, every position, every property, each limit at its edge, a scheme of the generation before). Of the other 14, 8 are the last lines of
`ColorRemap::fromOklch()`, for a lightness no colour of a sheet has, and 6 are branches no test reaches yet
(`ContrastReport` 3, `DarkImages` 2, `ColorRemap` 1).

**Survived, 286.** Read by group on 2026-12-31, not one by one. The numbers are those of the second run; in the
third, the row `ContrastReport` is `Surfaces` 82 and `ContrastReport` 23, `ColorRemap` has 63, and `SeeThroughText`
has 21: casts, `>=` or `>` where two ratios would have to be equal to the last digit, a `preg_split` that fails, and
the limit of 3:1 itself, a constant (2 more among the not covered). In the fourth run `SeeThroughText` has 26 and the
total is 291; the code of the hint to generate again (18 mutants: 16 noticed, the 2 of the constant not covered) adds
none.

| Where | Mutants | What they are |
|---|---|---|
| `ContrastReport` | 122 | The pairing of text with its surface: order of the checks, positions in a selector, which rule wins. The reference fixture (`tests/fixtures/contrast.*`) and the small sheets of `ContrastRulesTest` pin the result, not every step. **The largest gap left.** |
| `ColorRemap` | 67 | Limits no real colour meets exactly (`>` or `>=` at 0.18, at 0.35, at the edge of sRGB), one step more or less in a search that has long settled, casts, and the tolerance of the gamut check |
| `SheetStore` | 21 | Name of the temporary file (8), the size comparison of the diff with gzip (8), order of the checks around `mkdir` and a read (5) |
| `DarkImages` | 21 | Type checks that only another YOOtheme could make fail, defaults nobody can see |
| `CssDiff` | 15 | Casts, and ends of loops that a compiled sheet always reaches the same way |
| `Guard`, `Updates` | 12 | Shared files: the format of the log line, defaults nobody can see |
| The rest, in ten classes | 28 | Casts, defaults nobody can see, numbers in calls where both mean the same |

## Traps

- **Never pass `--processes`.** Pest hands it to the run of every mutant, PHPUnit refuses the unknown option, and a run
  that fails counts as a mutant noticed: 100 % of the covered code, meaning nothing. `--parallel` alone uses the CPUs
  the process may use.
- **Every test file must run alone.** `--parallel` gives each file its own process; a class or function defined in
  another test file is not there. The first run here failed for that: `tempDir()` lived in one test file and was used
  by another. Helpers shared by test files are in `tests/Support/`.
- **A constant set by one test file is there for the next** when all run in one process (`composer test`), and not
  when each runs alone. `CustomizerCaptureTest` reads `_JEXEC` for that reason.
- **`composer mutate` has no time limit** (Composer stops other scripts after 300 seconds).
- Ids change with the path of the repo and with every edit of the file: they are good for one sitting.
