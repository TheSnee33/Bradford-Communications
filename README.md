# Bradford Communications — bradfordcomm.com

Static website for Bradford Communications LLC: AI music, music videos and the
*Synthetic Intelligence & Human Integration* curriculum. Plain HTML, CSS and
JavaScript with no build step, so it runs on any Apache host such as BlueHost.

## Layout

| Path | What it is |
| --- | --- |
| `index.html` | Home: hero, services, portfolio, curriculum overview, contact form |
| `curriculum.html` | Full 13-module curriculum with a module sidebar |
| `404.html` | Not-found page (wired up in `.htaccess`) |
| `css/site.css` | All styles, light and dark theme |
| `js/config.js` | **The one file to edit** for Firebase and media hosting |
| `js/data.js` | Data layer: JSON today, Firestore when configured |
| `js/main.js`, `js/curriculum.js`, `js/ui.js`, `js/page.js` | Page scripts |
| `data/media.json` | Videos and tracks shown in the portfolio |
| `data/curriculum.json` | Curriculum modules (title, part, summary, body HTML) |
| `media/` | Web-optimized images, audio (MP3) and short videos |
| `.htaccess` | HTTPS + www redirect, caching, security headers for BlueHost |
| `AI Music/`, `AI Curriculum/`, `Slideshow Enhancement/`, `Teaching_Materials/` | Source masters. Not part of the website and never deployed |

## Editing content

- **Add or change a video or track:** edit `data/media.json`. Paths are relative
  to the site root. A video marked `"external": true` is loaded from
  `externalMediaBaseUrl` in `js/config.js` (for files too large for Git).
- **Edit the curriculum:** edit `data/curriculum.json`. Each module's `bodyHtml`
  is the HTML shown on the curriculum page.

## Preview locally

The pages load JSON with `fetch`, so open them through a local web server
rather than by double-clicking the file:

```
python -m http.server 8000
```

then visit http://localhost:8000.

## Deploying to BlueHost

The site is everything in this list, uploaded to `public_html/`:

```
index.html  curriculum.html  404.html  robots.txt  sitemap.xml  .htaccess
css/  js/  data/  media/
```

**Large videos.** *I Am The Storm* and *The Rain and the Rise* web versions are
too big for Git. Upload `i-am-the-storm.mp4` and `rain-and-the-rise.mp4` to
`public_html/media/video/` with BlueHost File Manager or FTP. Until they are
there, those portfolio cards show the poster with "Full video coming soon".

**Option A, by hand:** upload the files above with BlueHost's File Manager or
an FTP client.

**Option B, GitHub Actions:** add three repository secrets
(`BLUEHOST_FTP_SERVER`, `BLUEHOST_FTP_USERNAME`, `BLUEHOST_FTP_PASSWORD`, from
BlueHost cPanel > FTP Accounts), then run **Actions > Deploy to BlueHost > Run
workflow**.

## Connecting Firebase

1. In the Firebase console, add a **Web app** to the project and copy its config.
2. Paste it into `firebase:` in `js/config.js`.
3. Create Firestore collections with the same shapes as the JSON files:
   - `videos` and `tracks`: one document per item in `data/media.json`, plus a
     numeric `order` field.
   - `curriculumModules`: one document per module in `data/curriculum.json`
     (it already has the numeric `number` field used for ordering).
   - `contactMessages`: written by the contact form.
4. Firestore security rules: allow public **read** on `videos`, `tracks` and
   `curriculumModules`; allow public **create only** on `contactMessages`, with
   no public read. Content writes should be limited to signed-in admins.

Until `firebase` is set, the site reads the bundled JSON and the contact form
opens the visitor's email app addressed to `contact@bradfordcomm.com`.
