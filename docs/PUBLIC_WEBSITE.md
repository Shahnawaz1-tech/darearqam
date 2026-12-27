# Madrasa public website (`/`)

Added 2026-12-22. When a public madrasa is configured, this website is the home page
and the product landing page moves to `/software`. `/madrasa` keeps working.

Set `MADRASA_SITE_IS_HOME=false` to keep the product page on `/`. The product page
also stays on `/` when `MADRASA_PUBLIC_TENANT_ID` is empty or matches no madrasa.
Visitors see the madrasa website in Urdu until they choose another language.

## Turning it on

1. Back up the database, then run `php artisan migrate`.
2. Set `MADRASA_PUBLIC_TENANT_ID` in the server environment to the madrasa's tenant id.
   Without it `/` shows the product page and `/madrasa` shows "The website is not set up yet".
3. Run `php artisan storage:link` if `public/storage` does not exist, and `npm run build`.
4. Sign in as an owner or admin and open **Settings → Website** (`/admin/homepage`).
   **Add starter content** fills only empty fields with the text the previous page had
   written into its code (contact details, founders, admission steps), six service
   cards and one department per active class type. Review it before going live.

## Where content lives

| Content | Table |
| --- | --- |
| Settings, sections, navigation, about, pages, prayer, app, SEO | `homepage_settings` |
| Slides, services, statistics, departments, questions, articles, books | `homepage_entries` |
| News and announcements | `notices` (only audience "all" is public) |
| Photo gallery | `gallery_images` |
| Contact messages | `contact_inquiries` |
| Position holders | `position_holders` (no admin screen yet) |

Branch admins cannot open the Website screen. They can still publish notices, which
appear in public news.

## Rules to keep

- A question cannot be published without an answer and the approving scholar's name.
  The questions section is off by default.
- Book PDFs are on private storage; "read online" and "download" are separate permissions.
  A visitor who may read a PDF can still save it from their browser.
- Links accept only internal paths, `#anchors`, `https`, `tel` and `mailto`.
- Prayer times are calculated in `App\Services\PrayerTimes` from the entered
  coordinates. Check them against the local masjid timetable before publishing.
- The Hijri date uses the Umm al-Qura calendar plus an adjustment of up to two days.

## Server limits

PHP `upload_max_filesize` and `post_max_size` must be at least 20 MB for PDFs.
