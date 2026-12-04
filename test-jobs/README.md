# Test jobs for "See your home with a new finish"

These check how good the AI previews are on real houses, and compare the two
ways the site can make them:

- **Crop and blend** (`crop`, the default): only the marked house, plus a
  margin, is sent to the AI; the result is blended back into the photo, so
  the neighbours and the street can't change.
- **Describe the area** (`describe`): the whole photo is sent, with the house's
  position given in words; everything outside the box is still put back
  afterwards.

Whichever scores better goes in the settings file as `'mode'`.

## Adding a job

Make a folder here (one per house) with:

- `before.jpg` (or `.png`, `.webp`): the house before the work, under 20 MB
  and 40 megapixels. iPhone HEIC photos need converting to JPEG first.
- `after.jpg` (optional): the same house after the job, to compare with.
- `job.json`: what was done, using the ids in `assets/finishes/finishes.json`:

```json
{
  "name": "Semi-d in Raheny, 2024",
  "choice": {
    "finish": "marble-dash", "colour": "white-10-brown",
    "brickArea": "ground-floor", "brickColour": "rustic-red", "pointing": "grey",
    "quoins": "none", "band": "none", "sills": "white"
  },
  "box": [0.18, 0.12, 0.82, 0.95]
}
```

`box` (left, top, right, bottom, as fractions of the photo) is optional: without
it the run asks the photo check where the house is, as the page does.

The best jobs are past ones with real before and after photos, with `choice`
set to what was actually done. Only use photos of customers' homes with their
permission. The photos and results stay on your computer: `.gitignore` keeps
`before.*`, `after.*`, `out/` and `report.html` out of the repository.
`sample-job` uses a photo that is already on the website.

## Running it

You need Node 20 or newer, and the `test_token` from the settings file on the
server. In a terminal, from the website folder:

```sh
VIS_TEST_TOKEN=the-test-token node test-jobs/run.mjs
```

Options: `--modes crop` (or `describe`) to try one way only, `--budget 5` to
change the spending limit for the run (in euro, default 5), `--endpoint URL`
for a test copy of the site, and folder names to run only those jobs.
`--report-only` rebuilds the report without calling the AI.

Each preview costs about 7 cents, so the default €5 covers about 35 jobs in
both modes. The run stops before it would go over its budget, and the
website's monthly cap still applies to test runs.

Then open `test-jobs/report.html` in a browser. For each preview, score the
four points (finish and colour, windows and doors unchanged, neighbours
unchanged, looks real); the bar at the top adds them up for each mode. Use
"Download scores" to keep them.
