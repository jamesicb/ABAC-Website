# Absolute Acrylics website

Static site: `index.html`, `privacy.html`, `css/home.css`, `js/home.js`, and media in `assets/`.

- The homepage has a slim header (logo: from James's van artwork, "Absolute Acrylics, External Insulation Professionals" beside the sun on its white disc, taken from his photo of the van with the blue background and sunburst removed and the lettering in navy, saved as a see-through `assets/images/logo.webp`; its `src` has a `?v=` tag, so change that when the file changes; and three badges that dip over the photo: 10-year guarantee (it covers all work Absolute Acrylics does; the badge has no room to say so, so its hover text and screen-reader text do), Google rating (4.76, not linked, as there is no reviews link to point to) and SEAI registered, each with a thin white trim along its pointed bottom; on phones the three badges sit in a row under the logo). Beside the badges, the phone number "(01) 848 3115" with a phone icon is a tap-to-call link (`tel:+35318483115`); on tablets it shows the icon only, and on phones it is a small outlined "Call" pill beside the logo. Then a large rounded photo of the finished job with a card overlapping its left edge (the card is white with pale blue tiles, and is drawn at 61% size, set by `--s` in `css/home.css`, with its text set bigger by the same amount (`--k`) so it comes out at the page's type sizes; on screens too short for it, `js/home.js` shrinks it a little, to no less than 85%, so it stays inside the photo), raised 10% of the photo's height above centre (less on short screens, so it stays 16px inside the photo) (the page's headline "External wall insulation for Dublin homes", the line "Warmer rooms, lower bills, up to €8,050 SEAI grant.", then "This Home’s benefits from insulation" over four small tiles: BER rating, energy savings, property value increase and SEAI grant, then a "Get my free quote" button in the sun logo's gold with navy text, the one main button on the page). If a screen is too short for the card over the photo, it hangs below the photo and `js/home.js` moves the heading and tiles below down just enough to clear it. After the photo come four benefit tiles in a 2x2 grid (energy savings, property value increase, a fresh new look and CO₂ reduction), each with a short benefit line under its title ("Save up to €2,500 a year", "Could add €40,000–€50,000 to some homes", "Even a 1960s house can look 21st-century" and "Less energy wasted, lower CO₂ emissions"). On tablets the card sits over the left of a full-width photo (up to 700px tall), and on phones it sits below the photo.
- The photo rotates between twelve finished jobs every 3 seconds, with a pause button and dots to jump between them (`js/home.js`). The photos are `assets/images/finished-house-*.webp`, `job-5-*.webp`, `job-11-*.webp` (a semi-detached with a single-storey extension), `job-6-*.webp`, `job-2-*.webp`, `job-4-*.webp`, `job-3-*.webp`, `job-8-*.webp` (a mid-terrace), `job-9-*.webp` (a semi-detached with a front extension), `job-10-*.webp` (a semi-detached with a bay window) `job-12-*.webp` (a semi-detached with two bay windows) and `job-13-*.webp` (a detached house with a garage) (shown in that order), made from James's photos in `assets/source/` (`job-after.jpg`, `job-2.jpg` to `job-13.jpg`; James had the job 7 house taken out of the rotation in December 2026). James's photos for jobs 8 to 13 were small (547 to 930 pixels wide); the taxi's licence number on job 13 is painted out, so they only come in 1000 and 1400 wide versions and look softer than the others; the house number on job 9 is painted out. The job 2 to 7 sources have camera details removed, and house numbers and names, a reflected number plate, a parcel label, a bin sticker and a person seen through a window hidden. Each photo shows at least 78% of its height (71% for the two squarest, job 2 and job 10, on laptops and desktops), so the squarer ones aren't zoomed right in; any room left at their sides is filled with a blurred copy of the photo. On laptops and desktops the photo frame is never wider than the 4:3 photos need, so they have no blurred strips: on screens wide for their height (such as 1530x707) the card grows, keeping its shape, into the spare room as far as the photo's height allows (`fitHero()` in `js/home.js` sets `--s` on `.first`), and anything still spare is cut from the right of the frame, with the badges moving in to stay over it. Each photo's shape comes from its `width` and `height` attributes, so a new photo needs those set correctly (`--fit` and the per-photo `--py` in `css/home.css` tune it).
- Under the tiles is a testimonials section ("Hear From Our Customers") with four review cards. When it scrolls into view the cards rise from below the screen: they sit two to a row (no wider than 1200px, so review lines run about 60 to 70 characters): cards 1 and 3 on the left rise the full way, cards 2 and 4 on the right rise half as far and sit lower (`--rise` in `css/home.css`). On phones the cards stack in one column and each rises as it comes into view. The four cards hold reviews James supplied, word for word with the names as he gave them; each opens with a short bold quote taken from its own review. The photos are general job photos, not the reviewers' homes. Keep customer names out of image file names and alt text.
- Under the testimonials is an FAQs panel (four insulation questions, answered only with confirmed facts and figures James supplied) beside a second free quote form. Each question is a drop-down: its arrow opens the answer, and opening one closes the others. Side by side, `js/home.js` keeps the FAQs panel tall enough for its longest answer, so opening one never makes either panel grow. On computers the two panels sit side by side at the same height; on tablets and phones they stack.
- The quote form (beside the FAQs, near the bottom) asks for name, phone number, email (optional), address and an optional message, under the heading "Get your free quote today" and "+2,000 Completed Projects", with a line saying what happens next ("Send your details and our secretary will be in touch to book an appointment."); its "Get my free quote" button matches the card's: sun gold with navy text. Each benefit tile under "Why Insulate Your Home?" shows its benefit line and "(click for details)" and opens a short pop-up explaining it, ending with its own line asking them to request a free quote and a "Get my free quote" button (white text) that jumps to the form. `index.html#enquire` jumps straight to it. The four small tiles in the top card don't open anything; under them, a "Get my free quote" button as wide as the two tiles together jumps to the form. Each tile can also show a figure for the house in the photo, changing as the photos rotate: add `data-ber`, `data-energy`, `data-value` and `data-grant` to that photo's `<img>` in `index.html`, plus an optional small line under a figure with `data-ber-note`, `data-energy-note`, `data-value-note` or `data-grant-note`. Only use figures James supplies; a tile with no figure shows just its label. All twelve photos carry their houses' figures. Under the tiles a small line reads "(All values are estimates and vary between houses)".
- The site icon (favicon) is the same sun, with no background: `favicon.ico` (16, 32 and 48px) and `assets/icons/favicon.svg` for browser tabs, `apple-touch-icon.png` (on white) for iPhone home screens, and `site.webmanifest` with `assets/icons/icon-192.png` and `icon-512.png` for Android. Both pages link them in their `<head>`.
- Type follows uxpeak's guidance: Lexend for headings and Figtree for text, at four sizes set on `:root` in `css/home.css`: `--fs-label` 13px (labels and notes), `--fs-body` 16px (text and buttons), `--fs-title` 20px (titles and figures) and `--fs-head` 26px to 30px (headings, including the headline in the top card). Weight and colour show what matters, not extra sizes. Buttons are semibold, headings have slightly tight letter-spacing, the top card's figures use equal-width digits so they don't shift as the photos change, and the badges' small words are 10px. The logo and badges are artwork and keep their own sizes.
- The homepage's background (behind the header and between sections) is a light warm stone, `#f6f2eb`, set by `--page` in `css/home.css`; the cards, tiles, reviews, FAQs panel and quote form are white with a thin blue-grey border (the small tiles inside the top card are pale blue).
- `privacy.html` still uses the older `css/site.css`.
- `index.html` loads `css/home.css` and `js/home.js` with a `?v=` tag on the end (the date, plus a letter for later changes that day). Change it whenever either file changes, so browsers and the host's cache fetch the new copy instead of an old one. The logo's sun colours are set on the SVG itself for the same reason.
- The earlier cinematic scroll version lives on the `claude/cinematic-scroll-site-wiweu9` branch.

Run locally with any static server, for example `python3 -m http.server 8080`, then open http://localhost:8080.

## Quote form

Both quote forms (the top card and the one beside the FAQs) work the same way. Each enquiry is sent two ways at once, and the visitor sees the thank-you pop-up (James's wording) if either one gets through:

- **Supabase.** Saved as a row in the `quote_enquiries` table (name, phone, email, address, message, which form, the time it came in, and a `contacted` tick box for the team). Read them in the Supabase dashboard under Table Editor > `quote_enquiries`. If the visitor's browser can't reach Supabase itself (an ad or privacy blocker, a flaky connection), the page hands the enquiry to the website's own server instead (`api/enquiry.php`), which saves the same row.
- **Email.** Posted to FormSubmit (`https://formsubmit.co/ajax/fiona.abac@gmail.com`). The first time it is used, FormSubmit emails fiona.abac@gmail.com an activation link; emails arrive once that link is clicked.

If both fail, the reasons are written to the browser console ("Quote form: the enquiry did not send") and a pop-up shows the phone number and a copy of their details to email instead.

### Supabase setup

The site uses the Supabase project `tfnjbqnagdfrexoegbdi` (EU, Frankfurt). The table was created from `supabase/quote_enquiries.sql`, which lets the website add enquiries but not read, change or delete them; run it in SQL Editor to recreate the table in another project.

`SUPABASE_URL` and `SUPABASE_ANON_KEY` at the top of the "Quote form" section of `js/home.js` hold the project URL and its default publishable key. These are safe to have in the page. Never put the `service_role` or secret key in the site. Blank them to send by email only.

## See your home with a new finish

A section under the benefit tiles (`#visualise`) where a homeowner adds a photo of
the front of their house, marks the house with a box, chooses a finish (render,
dash or brick, a colour, brick on part of the house, and optional quoins, band
and sills) and gets an AI preview with a before/after slider. "Get a quote for
this look" fills the quote form's message with the chosen finish and jumps to it.
The link to it is on the hero photo on tablets and laptops, and in the card on phones.

- `js/visualiser.js` runs the section. `js/home.js` loads it only when the
  section comes near or a link to it is used, and `js/vendor/heic2any.min.js`
  (MIT licence) loads only for iPhone HEIC photos the browser can't open.
- In the browser the photo is turned upright, shrunk to 1600px and saved as a
  new JPEG, which drops its location and camera data. The homeowner must tick
  the consent box first.
- `api/status.php` says whether the preview is on and how many previews the
  visitor has left today. `api/check.php` takes a quick look at the photo (is
  it a house, where is it, is the ground floor brick) and suggests the box.
  `api/visualise.php` makes the preview and sends it straight back. Nothing is
  saved: photos and previews only exist in memory while the request runs.
- `api/_lib/` holds the shared code (never served): `bootstrap.php` (settings,
  limits, spending, Turnstile), `Imaging.php` (resizing and blending the edit
  back in), `Prompt.php` (turns the choices into the AI instruction),
  `Gemini.php` (the AI service; another provider can be added behind the same
  two methods) and `Mock.php` (a stand-in for local testing).
- By default only the marked house, plus a margin, is sent to the AI, and the
  result is blended back into the photo, so neighbouring houses can't change
  (`'mode' => 'crop'`). `'describe'` sends the whole photo instead. Either way,
  everything outside the box and its margin is put back exactly as it was.
  Tested on 10 past jobs from EcoMap (December 2026), crop did as well or
  better on 9 of 10. The AI sometimes hands the picture back slightly zoomed
  or moved, more often when many options are picked, which pasted in as it
  came showed a second roof and doubled windows. So the area sent is cut to a
  shape the AI makes exactly (`Imaging::toModelShape`), at most 4 labelled
  reference photos go with it, and the edit is lined back up with the photo
  before blending (`Imaging::alignTo`, about a second). Each preview is then
  checked to see its outlines line up with the photo
  (`Imaging::structureMatch`); if the AI redrew the scene instead, it tries
  once the other way, and otherwise tells the visitor. To test the line-up
  without the AI, set `'mock' => ['reframe' => [0.88, 0, 0.06]]`.
- Limits: 10 previews and 40 photo checks per visitor per day (counted against
  a hashed IP address, cleared after a few days; a preview that fails isn't
  counted), Cloudflare Turnstile against scripts, and a monthly spending cap
  (€50) after which the section says the preview is resting until next month.
- Errors (not a house, too big, wrong type, the day's limit, the AI not
  answering, the feature resting) each say what to do and offer the quote form.

### Finishes

`assets/finishes/finishes.json` lists the groups, finishes, colours, brick
colours, pointing, brick areas and details. Each has reference photos (in
`assets/finishes/`) and a `texture` description, both sent to the AI. Add or
change finishes there; no code changes are needed. Lines marked `needsReview`
were written from photos and need checking by Absolute Acrylics.

In December 2026 the colours and blends seen on the EcoMap jobs were added:
eleven NCS acrylic colours plus Bright White, four dash blends (white with 10%
black, with 10% barleycorn, with 5% red and 5% black, and white on an ivory
base), and Warm Blend, Aegean, Anthracite Grey, Natural Red & Cream Blend and
charcoal stacked stone in the brick colours.
Their reference photos are cropped from the EcoMap after photos, and each has a
`seenOn` note saying which jobs it came from. Their swatches are close
approximations of the NCS codes, not exact matches. `js/visualiser.js` loads
the file with a `?v=` tag, so change that tag whenever this file changes.

### Settings on Hostinger

The settings live in one file outside `public_html`, never in the repository:
`domains/absoluteacrylics.com/private/visualiser-config.php`. Copy
`api/_lib/config.sample.php` there and fill it in:

1. **Gemini API key**: in Google AI Studio (aistudio.google.com), on a project
   with billing turned on (the paid tier, so photos aren't used for training,
   and required for visitors in Ireland), create an API key.
2. **Turnstile**: in the Cloudflare dashboard, Turnstile > Add widget, for
   `absoluteacrylics.com`, "Managed". Copy the site key and the secret key.
3. **Database**: in hPanel > Databases > MySQL Databases, a database and user.
   The tables (`api/_lib/schema.sql`) are made automatically the first time the
   preview is used. The app connects to `127.0.0.1`.
4. **hash_secret** and **test_token**: two long random strings.
5. **monthly_cap_eur**: the most it may spend in a month (default 50).

`'enabled' => false` switches the section to "resting" at once. It also rests
until the Gemini key and both Turnstile keys are filled in.

### Trying it locally

```sh
VISUALISER_CONFIG=/path/to/local-config.php php -S 127.0.0.1:8130
```

with a local settings file that uses `'provider' => 'mock'` and an SQLite
database (`'dsn' => 'sqlite:/path/to/vis.sqlite'`, tables from
`api/_lib/schema.sql`): the stand-in returns a washed-out copy of the photo,
so the whole flow can be checked without spending anything.

### Test jobs

`test-jobs/` holds a script that runs real houses through the live preview in
both modes and builds a side-by-side report to score them. See
`test-jobs/README.md`.
