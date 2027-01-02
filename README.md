# R1 bus times

Live TfL bus arrivals on a Rabbit R1, for the stops you wait at on the way out and the way back.

The R1 loads one small web page, 240 by 282 pixels, served by this Laravel app. Inside a period the page asks the app for arrivals every 20 seconds. The app asks TfL, caches the answer, and sends back the next buses for the right stop.

There is no database. Logins live in one JSON file, `people.json`, on the default filesystem disk. The R1 link token is in `bus.json`, with the stops in `stops.json` and the [train journeys](#train-times) in `trains.json` beside it. The optional [lock screen reader](#lock-screen-reader) keeps its own in `school.json`.

## How it behaves

There are two periods on weekdays. Morning runs 06:30 to 09:00 and afternoon runs 14:30 to 15:30, London time. Each period has an outward stop and an inward stop, so four stops in total. You can leave any of them unset.

Inside a period the R1 shows the outward stop first.

- Tap the header or press the side button to flip between outward and inward.
- Turn the scroll wheel to move through the list.
- The line under the stop name says which direction is showing, for example "Outward, towards Battersea".
- The number in the top right counts down the seconds to the next automatic refresh.

Outside a period the R1 shows when the next one starts and does not call TfL. The page stops asking the app too, and starts again by the R1's own clock when the next period begins, so a hibernating host can sleep with the R1 left open.

- Press "Check now" or the side button to fetch the upcoming period's buses once.
- Tap the header to check the other direction.

When a period ends, the screen goes back to outward.

If TfL stops answering, the app serves the last good result for up to 15 minutes and the footer says how old it is. If the R1 loses its connection for a minute, the bus times come off the screen. Old bus times are worse than none.

## The website

- `/` is a public home page. Its times and email are made up in `home.blade.php`, so keep real stops, times and school details out of it.
- `/d/<link>` is a person's own dashboard: the next buses and trains, and the days ahead. `/dashboard` leads to it. See [People and households](#people-and-households).
- `/setup` takes a new household through its school, stops and travel times. Its organiser lands there after joining.
- `/admin` shows what needs doing, the household's devices now or at a time you pick, and the next school day.
- `/admin/reminders` is where you add your own reminders, for one day or every week.
- `/admin/people` is where people are invited and removed.
- `/admin/emails` is where school emails are checked and approved.
- `/admin/weeks` looks up what was approved for any day or week, and the emails it came from.
- `/admin/school` holds the finish time, term dates and days off.
- `/admin/buses` holds the bus stops that the dashboard shows and the devices choose from.
- `/admin/trains` keeps the train journeys and shows their next departures.
- `/admin/day` is the timeline of a school day: which buses, trains or school screen come first, and when.
- `/admin/devices` says whether the household has an X4 Pro or an R1. The admin leaves out the ones it does not have.
- `/admin/reader/layout` is the X4 Pro: its layout and text size, preview and set up, each on its own tab.
- `/admin/r1` chooses the stops the R1 shows, and has its link. `/admin/r1/preview` shows its screen at any date and time.

`x-reader-screen` draws the reader's screen from the same data the reader gets. If you change the drawing in `reader/app/lib/screen.lua`, change `resources/views/components/reader-screen.blade.php` too.

## Run it locally

You need PHP 8.4 or newer, Composer and Node.

```sh
composer install
npm ci
npm run build
cp .env.example .env
php artisan key:generate
php artisan bus:make-admin you@example.com
php artisan serve
```

Locally `people.json`, `bus.json`, `stops.json`, `school.json` and the rest are written to `storage/app/private/`. Delete them to start again.

`npm run build` makes the styles for the home page and the admin. While working on them, run `npm run dev` instead.

Then open `http://localhost:8000/login`, sign in, add your stops under Bus times, then add the Rabbit R1 under Devices and choose them there. TfL lists every stop at a place with its letter and where it heads, so pick the one on your side of the road.

`TFL_APP_KEY` in `.env` is optional locally. TfL rate limits requests without a key, so set one in production. Keys are free from the [TfL API portal](https://api-portal.tfl.gov.uk/).

## People and households

A household is a group of people who share one set of stops, school details, reminders, emails and devices. Everyone in it sees the same dashboard and can change everything in the admin. Nobody can see another household's.

- `bus:make-admin` sets the login of the site's owner, who organises the first household.
- Each household has one organiser, who invites and removes the others at `/admin/people`. The owner also starts and deletes other households there. There is no public sign up.
- An invitation is a link that works once, for three days. The person picks their own password with it. The site sends no email, so whoever made the link passes it on. A new link is also how a forgotten password is reset.
- Each person's dashboard has its own random address to bookmark or add to a home screen. It is not a key: it asks for a login, and for anyone but its owner it answers 404, the same as an address that does not exist.
- Each person picks how their own dashboard looks with the Style button on it: White and red, Loose Lace, Big and clear, Departure board or Picture. The choice is kept with their login in `people.json`. To add one, name it in `DashboardTheme`, style it under the same name in `app.css` and draw it in `theme-swatch.blade.php`.
- A login lasts 30 days from the last visit.

`JsonFile` asks `CurrentHousehold` whose file to use, so stores need no household passed to them. It is the household of whoever is signed in, or the one a device's token belongs to. With neither it throws, so new code that forgets to say fails instead of showing someone's data. Anything cached that holds a household's data has to go through `JsonFile` too, or have the household in its key. The first household's files are at the top of the disk and the others' are under `households/<id>/`.

### Encryption

Every file is encrypted with `APP_KEY` before it is saved, and so are the copies of them the app caches. They are only decrypted while the app answers a request. Whoever gets into the bucket, or a copy of it, sees nothing but file names, sizes, dates and the random ids of the households.

It does not protect against someone who has the key, controls the running app or signs in as a person in the household.

- **Keep a copy of `APP_KEY` somewhere safe, such as a password manager.** Without it the files cannot be read by anyone, logins included. Never run `key:generate` on the live site.
- Files from before this was added are still read, and are encrypted when they are next saved. `php artisan bus:encrypt-files` does them all at once. Run it once after deploying, when nobody is making changes, because the command may not share the app's locks. It checks each file before replacing it and can be run again.
- To go back to a release that cannot decrypt, run `php artisan bus:encrypt-files --undo` first.
- To change the key, set the new one as `APP_KEY` and the old one as `APP_PREVIOUS_KEYS`, deploy, run `php artisan bus:encrypt-files`, then remove `APP_PREVIOUS_KEYS`. Anyone who has not opened the site since the change has to sign in again.
- A file saved with another key gives an error and is never replaced.

## Get it on the R1

The R1 installs a creation by scanning a QR code that points at a URL. The R1 has to reach that URL over the internet, so `localhost` will not work.

### 1. Put the app on a public HTTPS address

Deploy it to any host that runs Laravel and can give it a disk that survives a deploy. On Laravel Cloud that disk is an object storage bucket, because the app's own filesystem is wiped on every deploy.

1. Create a Laravel Object Storage bucket and attach it to the environment. Make it **private** and mark it as the default disk. The files in it are [encrypted](#encryption), but a public bucket would still serve them all at public URLs. Visibility is fixed when the bucket is created.
2. Set these environment variables:

   ```
   APP_ENV=production
   APP_DEBUG=false
   APP_KEY=your-key
   APP_URL=https://your-host
   TFL_APP_KEY=your-key
   SESSION_DRIVER=cookie
   SESSION_LIFETIME=43200
   CACHE_STORE=file
   QUEUE_CONNECTION=sync
   ```

3. Make sure the build commands include `npm ci` and `npm run build`. Without them every page except the R1's fails.
4. Remove `php artisan migrate` from the deploy commands if it is there. There is nothing to migrate.
5. Deploy, then run this once from the environment's command runner:

   ```sh
   php artisan bus:make-admin you@example.com
   ```

In production the login cookie is only sent over HTTPS and every link the app makes is an HTTPS one. Signing out signs you out of every browser. Running `bus:make-admin` again replaces the owner's login and does the same.

The app needs no database and no queue worker. It has one [scheduled task](#school-emails), which deletes old school emails every night at 03:30 UTC. On Laravel Cloud, open the App cluster, turn on **Scheduler**, then save and redeploy. A sleeping app is woken for it. On another host, run `php artisan schedule:run` every minute from cron. Do not run more than one instance. The cache, the rate limits and the locks around saving are per instance.

If the host has no terminal to prompt on, pass the password inline with `--password='...'`. It will show in that runner's command history, so prefer the prompt when you have one.

To try it before deploying, tunnel the local server with `cloudflared tunnel --url http://localhost:8000` or `ngrok http 8000`. Set `APP_DEBUG=false` first, or an error page shows your settings to anyone who has the address. The R1 only works while the tunnel is up.

### 2. Copy the R1 link

Sign in at `/login` on the public address, add your stops at `/admin/buses` and choose them at `/admin/r1`. The "R1 link" section at the bottom of `/admin/r1` shows a URL like `https://your-host/r1/<token>`. Copy it.

### 3. Make the QR code

Rabbit publishes a QR generator in the [creations SDK](https://github.com/rabbit-hmi-oss/creations-sdk). Clone the repo and open `qr/final/index_fixed.html` in a browser. Fill in the form:

| Field | Value |
| --- | --- |
| Title | Bus times |
| URL | the R1 link from step 2 |
| Description | anything you like |
| Icon URL | optional, any public image |
| Theme color | `#ff6b00` matches the page |

The QR code holds those five fields as JSON. Nothing else is involved.

### 4. Scan it

Point the R1 camera at the QR code. The creation appears on the device. Open it and the bus times load.

### Keep the link private

The token in the R1 link is the only thing protecting the page. Anyone with the link or the QR code can see your bus times. If it leaks, press "Replace link" on that page. The old link stops working at once, so make a new QR code and scan it again.

## Lock screen reader

The same app can feed an Xteink X4 Pro. The reader shows buses at the start and end of the school day and the school week in between, on its lock screen. The site decides what to show and the reader only draws it.

| When | Shows |
| --- | --- |
| Inside a block you set on a school day | What the block says: buses, trains, the week, today or what is next |
| Between two bus or train blocks | The week: dates, book, phonics and maths |
| Before the first bus or train block | What today needs |
| After the last bus or train block, if tomorrow is a school day | What tomorrow needs |
| Weekends and holidays, and the evening before them | The next school day and the rest of its week, with anything on today or tomorrow first, or trains inside a block marked for every day |

Set the blocks on the timeline at `/admin/day`. Each can also say how often the reader checks. Left alone, that is every minute for buses, up to every 5 minutes for trains, up to every 30 minutes in the rest of the school day and up to every hour otherwise. It always checks when a block starts or ends.

An approved early finish moves the blocks marked for it by the same amount.

Under the buses there is a warning when TfL reports a problem on a route the stop shows, or has closed the stop. It asks about the routes saved with the stop, or the ones due if the stop shows every route. A box around the warning means the stop is closed or is named as one that may be missed. TfL writes these as free text, so `app/Services/BusWarnings.php` picks out the kind of problem and the road, and leaves the rest to TfL's website. It covers the whole route in both directions, because a problem further back delays the buses too. TfL does not mark ordinary delays on buses: late ones only show in the times. At most two warnings show, each in place of a bus, and they are up to five minutes old.

### Settings

Each part has its own page in the admin. "Edit as JSON" at `/admin/reader/setup` shows them all as text for pasting a whole set. They are kept in `school.json` on the private disk, apart from the stops, which the R1 shares and `stops.json` keeps. Pasting adds and changes stops but never removes one. They say where a child will be and when, so do not commit real ones.

```json
{
    "class": "Reception",
    "terms": [{ "start": "2027-01-04", "end": "2027-02-12" }],
    "closed": ["2027-01-22"],
    "normal_finish": "15:15",
    "stops": {
        "out": {
            "naptan_id": "490000007F",
            "name": "Angel Station",
            "letter": "F",
            "heading": "To Holborn",
            "routes": ["19", "38"]
        }
    },
    "periods": [
        { "start": "08:20", "end": "09:00", "stop": "out" },
        { "start": "12:00", "end": "13:00", "view": "today", "check_minutes": 60 },
        { "start": "14:30", "end": "15:15", "stop": "out", "follows_finish": true }
    ],
    "allowed_senders": ["school.example", "you@example.com"]
}
```

- `routes` limits the buses the X4 Pro shows. Leave it empty for every route. The R1 always shows every route.
- `periods` are the blocks of the timeline. `view` is `buses`, `trains`, `week`, `today` or `tomorrow`, and buses when left out. Buses need a `stop`. Trains need a `journey` from `/admin/trains`, written as its two station codes, such as `kgx-cbg`, and with `every_day` they also show on weekends and holidays.
- `check_minutes` is 1, 5, 10, 15, 20, 30 or 60. Leave it out for the usual pace.
- `follows_finish` marks the periods that move when school finishes early.
- `allowed_senders` takes whole addresses or whole domains. Email from anyone else is kept for you to look at but not sent to the model. A From address can be faked, so an email is only sent to the model once the sender has been confirmed, by DKIM, SPF or DMARC. The review page shows both addresses and whether that worked. Only when the Cloudflare worker is used and Cloudflare gives no answer, the email is read but marked as not confirmed, so approval is still the last check.

### Term dates

"Look them up for your school" on the same page finds the school on the [Department for Education's register](https://get-information-schools.service.gov.uk), asks GOV.UK which council page lists its term dates, and has the OpenRouter model read that page. Bank holidays come from GOV.UK. The dates go onto a calendar of the school year on that page, where pressing a school day makes it a day off. Nothing changes until you press Save.

There is no national list of term dates, and academies, free schools and faith schools can set their own. For those, or for INSET days, paste a link to the school's own page. It works for schools in England, and cannot read PDFs. Links are only followed to public websites. The chosen school is kept in `school.json`.

### Your own reminders

Reminders added at `/admin/reminders` show on the X4 Pro with the ones from school emails. A weekly one can keep to school days and can have a last day. One for a day off shows on that day and the evening before. They are kept in `reminders.json` on the private disk and are never sent to the model that reads the emails. Changing or removing a weekly one leaves the days before today as they were.

### School emails

A model on [OpenRouter](https://openrouter.ai) reads each email and pulls out the week. Nothing reaches the reader until you approve it at `/admin/emails`, where each item shows the words it came from. Requests only go to providers that support structured output and keep no data. Raw emails are deleted after 90 days, by `php artisan bus:delete-old-emails`, which runs every night. Until the scheduler is on, a household's are only deleted when its reader next asks for its screen or someone opens a page that shows school days or emails. At most 100 are kept, with the first 20,000 characters of each. Of emails that were not read, only the newest 20 and the first 5,000 characters of each are kept, because anyone can send one.

Each approved email belongs to the week it describes and the weeks of its dates, not the week it arrived. An email with neither belongs to the week it was sent. What was approved, with the email's subject and sent date, is kept after the text is deleted and can be looked up at `/admin/weeks`. Removing a weekly reminder stops it from that day and leaves the days before as they were. Approving the same email again replaces what it added before, except that changes to its weekly reminders start that day. While checking an email you can turn a date into a weekly reminder or back, change its weekday and give it a last day.

Set these on the host:

```
OPENROUTER_API_KEY=your-key
OPENROUTER_MODEL=anthropic/claude-haiku-5.5
POSTMARK_INBOUND_SECRET=a-long-random-string
SCHOOL_INBOUND_ADDRESS=your-server-hash@inbound.postmarkapp.com
```

You can paste an email into that page straight away. The overview at `/admin` says whether the key and the secret are set. To forward them instead, use [Postmark](https://postmarkapp.com):

1. In Postmark, make a server for this site. Each server sends its email to one address, so it cannot share one with another site.
2. Open its inbound stream. Copy the address there, which ends in `@inbound.postmarkapp.com`, into `SCHOOL_INBOUND_ADDRESS`.
3. Set the stream's webhook to `https://postmark:your-secret@your-site.example/api/inbound/postmark`, with the value of `POSTMARK_INBOUND_SECRET` in place of `your-secret`. Use only letters and numbers in it.
4. Forward school emails to your household's own address, shown at `/admin/emails`. If your mail provider sends a confirmation code, it appears on the admin page as an email that was not read.

Each household has its own address: the one in `SCHOOL_INBOUND_ADDRESS` with a random part added. The random part decides whose email it is, so keep it private. "Replace address" gives you a new one and the old one stops working. Email to an address nobody has is refused. Email to the plain address, without a random part, is only taken while the site has one household.

People can always forward from the address they sign in with. Any other sender has to be on that household's list. Out-of-office replies are dropped.

An email is only read when Postmark confirms the sender, by DKIM or SPF. Otherwise it is kept as not read.

The words in PDF and Word attachments are read with the email, up to 5 files, 4 MB and 20,000 characters in all, when the sender is allowed. The files themselves are not kept. Scans, pictures and other kinds of file are not read, and the review page says how many there were. A table in a PDF can come out in a jumbled order, so check dates from one.

#### With Cloudflare instead

The worker in `email-worker/` does the same job for a domain whose email goes through Cloudflare Email Routing. Set `SCHOOL_INBOUND_SECRET` to a long random string and `SCHOOL_INBOUND_ADDRESS` to an address on that domain, such as `school@your-domain.example`.

1. Put the site's address in `email-worker/wrangler.toml`.
2. Run `npm install`, `npx wrangler secret put INBOUND_SECRET` with the same secret, and `npm run deploy` in `email-worker/`. Merging does not deploy the worker, so run the last one again after any change to it.
3. In Cloudflare, under Email Routing, send that address to the `school-email` worker.
4. In the Email Routing settings, turn on Subaddressing, so that the same rule also takes in `school+anything@your-domain.example`.

Emails over 15 MB, and those to an address nobody has, are sent back.

### The reader app

`reader/app/` is a mini app for the reader's own XTOS Licorice firmware, build 26111201 or later. Nothing is flashed. The site packs it as an `.xtapp` file with its own address and your token inside, so treat the file like a password.

1. At `/admin/reader/setup`, press "Download the app".
2. Copy `howsmycommute.xtapp` to the root of the reader's SD card and open it from All Files to install it. If the Ink App menu is missing, tap Model ten times under Settings, About.
3. Set Settings, Display, Off wallpaper to Default.
4. Open the app and tap "Use as lock screen".

Download and install it again after you replace the token or change the Lua files. The address comes from the page you download it on, so use the public one, which has to be https. The package format is unofficial and was worked out by others, see `reader/LICENSE-xtapp`. A firmware update could change it.

The site draws the school screens as a picture (`app/School/ScreenImage.php`), because the reader's own text is black only and stops at 30 pixels. Changing that layout needs no new install: drag its parts into order at `/admin/reader/layout`. See any date and time without the reader at `/admin/preview`. Trains are drawn the same way. The buses are drawn by the app in the standard text size, so the minutes can count down. Without PHP's GD extension and FreeType the reader shows a plainer text layout.

The text size for every screen is picked at `/admin/reader/layout`: standard, large (1.2 times) or largest (1.4 times). A full page gets the largest size that leaves out and cuts short no more than the standard one does, except that fewer buses and trains may fit. Larger buses come as a picture too, which needs app 1.4.0 or later. An older app keeps drawing them in the standard size. When the reader is offline, the app draws the buses itself, so the minutes stay right.

In the open app the side buttons, a swipe, or Back and Next on the screen turn to the previous or next day. Days without school or anything on are skipped. Back goes as far as the first saved term, approved week or date, or reminder of your own, whichever is earliest. "Today", the Back key or two minutes without a press returns to the live screen. The lock screen always shows the live screen, because the firmware gives it no key presses.

The firmware stops using Wi-Fi on the lock screen when the battery is below 20%.

## Train times

TfL has no live times for National Rail stations such as Cambridge, so these come from National Rail's Live Departure Board.

1. [Register at the Rail Data Marketplace](https://raildata.org.uk/registerPartner) as an individual. Approval can take a few working days.
2. [Subscribe to Live Departure Board](https://raildata.org.uk/dataProduct/P-d81d6eaf-8060-4467-a339-1c833e50cbbe/overview). It is free.
3. Copy the Consumer key from the subscription's Specification tab and set `NATIONAL_RAIL_API_KEY` on the host.

If that tab shows a different address from the one in `config/services.php`, set `NATIONAL_RAIL_BASE_URL` too, up to and including `LDBWS`.

Add journeys at `/admin/trains`. Each one asks National Rail at most once every 45 seconds, for direct trains in the next two hours. Limits live in `config/trains.php`. If National Rail stops answering, the last good answer is used for up to 15 minutes and marked as old.

The station names in `resources/data/` are under the Open Database License, see the README there.

## Morning weather

The X4 Pro's morning screen has one line on the weather between the first trip out and the last one home, such as "Rain: likely from 14:00, take coats". It is for the first bus stop on the timeline that day, so there is nothing to set up. TfL says where the stop is, and [MET Norway](https://api.met.no/) gets that place to about a kilometre. A day with no bus block has no weather.

MET Norway needs no key. It asks each site to name itself, so requests carry `APP_URL`, and its data is under CC BY 4.0, hence the credit on the screen. The forecast is fetched at most every 3 hours, which is what MET Norway asks for in the UK. If it stops answering, the last forecast is used for up to 12 hours, and after that the line is left out. What counts as wet, cold or hot is in `config/weather.php`.

## Change the R1 times

Periods, weekdays and limits live in `config/bus.php`.

| Setting | Default |
| --- | --- |
| `windows` | morning 06:30 to 09:00, afternoon 14:30 to 15:30 |
| `weekdays` | Monday to Friday |
| `cache_seconds` | 20, also how often the R1 polls |
| `stale_minutes` | 15 |
| `max_arrivals` | 10 |

## Tests

```sh
./vendor/bin/pest   # the Laravel app
npm test            # the R1 page script, Node only, no install needed
lua reader/test/run.lua                          # the reader app, Lua 5.4 or 5.5
(cd email-worker && npm install && npm test)     # the email worker
```

Run them all. The reader tests use a stand-in for the device, so they check the app's logic and not the firmware. The Pest suite points the default database connection at nothing, so any code that reaches for a database fails. The page script tests load the script out of `resources/views/r1.blade.php` and run it against a fake DOM, so a change to the R1 screen can break them while Pest stays green.
