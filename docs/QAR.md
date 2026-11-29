# Plan: QAR, free AR posters and artworks

Scan the QR on a poster or painting → the phone's browser opens the camera → video or a 3D scene sits on the artwork. **No app.**

## Why

- **Traffic, not revenue first.** QAR is free and generous: the honey trap for the artist scene. Every scene carries a small "made with qr" mark and leads people to our tools (qr, scutoons, osct).
- **The gap:** the established AR-art tools need their own viewer app. Each download is a hurdle for every single viewer. We have the QR code already, so the browser is enough.
- **Agents:** there's no AR server in the remote MCP lists yet. `create_ar_scene` would be the first.
- **Proven tech:** osct already does browser image tracking with MindAR + three.js on real phones.

## One scene, three ways to build it

An **AR scene** = one trigger image (the artwork) + layers on top of it. All three ways write the same scene, so you can start in one and finish in another.

1. **Auto builder: drop any image.**
   - It checks whether the image tracks well (enough detail and contrast) and says so in plain words: "great", "OK", or "too plain, add texture or a frame".
   - It computes the recognition data in the browser (MindAR compiler, a few seconds).
   - It makes a **starter scene right away**, so there's a wow without any extra file: the artwork pops off the wall with Haring-style motion lines and bursts around the frame (reuse osct's `celebration.ts` effects).
   - Then video and 3D are optional cards (see 2).
2. **Editor** (in the app, mini-app type `ar`, same "basics first" rule):
   - Basic: artwork + one video on top, live preview, done.
   - Cards on demand: 🎬 Video (fit to artwork, loop, sound on tap) · 🧊 3D model (`.glb`, position/scale/rotate) · ✨ Effects (starter effects on/off) · 🔗 Button after viewing (link, e.g. to tickets or the shop).
3. **Chat (MCP):** "make my poster come alive with this clip" → `create_ar_scene(image, video?)` returns the QR image, a preview link and an editor link to fine-tune.

## What the scanner sees

1. Short camera note ("Point your camera at the artwork. Nothing is recorded or uploaded."), then "Start camera".
2. Camera view with the found indicator (from osct). When the artwork is found, the scene appears; video starts muted with a "tap for sound" button.
3. No camera or no permission: the video or scene plays flat on the page, so nobody hits a dead end.
4. Small footer: "made with qr · make your own AR poster" (the traffic hook).

## Reuse from osct

| osct (`client/src/components/…`) | Use in QAR |
|---|---|
| `ar-bridges/ar/tracker.ts` | MindAR controller wrapper: camera, tracking, pose |
| `ar-bridges/ar/view.ts` | three.js renderer and camera matching |
| `ar-bridges/ar/entities.ts`, `assets.ts` | video planes and `.glb` models on the target |
| `ar-bridges/ar/celebration.ts` | starter effects of the auto builder |
| `scan/found-indicator.ts` | "artwork found" feedback |
| `vendor/mind-ar/` | MindAR build (MIT), plus the browser compiler for the `.mind` files |

Leave out osct's book logic (spreads, entries, game config).

## Recognition data (`.mind`)

- **Editor and auto builder:** compiled in the creator's browser right after the drop, uploaded with the scene.
- **Chat-made scenes:** the server (PHP only) can't compile. The scene works immediately, and the viewer compiles in the browser the first time (a few seconds), then uploads the result once, with a one-time token. Everyone after that gets the stored file.

## Build and code

- New folder `qar/`: TypeScript + Vite, holds the viewer and the editor widget. It's built in the GitHub Action (Node is available there) into `app/assets/qar/`, so the server stays plain PHP. Everything is self-hosted, no CDN (privacy: no third-party requests on the scan page).
- `lib/steps.php`: new type `ar`. Config: `target` (image, `.mind`, width/height), `layers` ([{kind: video|model|image, file, x, y, scale, rotation, loop}]), `effects`, `button`.
- Files in `lib/uploads/{step}/` as today (deleted with the code, cleaned up hourly).
- Public scan page: `step.php` with type `ar` loads the viewer bundle.
- MCP + REST: `create_ar_scene`, `update_ar_scene`, `get_ar_scene`. Image and video by URL or base64 (size limits below). Bump `server.json` to 1.1.0 and update the tool list in `llms.txt` and `/en/developers`.
- Unlike the other mini-apps, AR scenes don't collect personal data, so **guests may make them too** (edit link like guest codes). That fits the honey trap better.

## Free tier and limits

Generous, but the server must survive a viral poster:

| | Free | Pro |
|---|---|---|
| Scenes | unlimited | unlimited |
| Artwork image | 10 MB | 10 MB |
| Video | 30 s, 25 MB, MP4/WebM | 3 min, 200 MB |
| 3D model | 15 MB `.glb` | 60 MB |
| "made with qr" mark | yes | can be removed |

- No server-side transcoding (shared hosting has no ffmpeg): the editor checks length and size in the browser and explains how to shrink a clip.
- Watch bandwidth per scene in the stats. If it gets expensive, move media to a CDN bucket (e.g. Bunny or R2) later.

## Phases

1. **Viewer + video overlay** (MVP): `qar/` package with osct's tracker/view, scan page, editor with artwork + video and live preview, `.mind` compile in the editor. Test on real posters.
2. **Auto builder + 3D:** trackability check, starter effects, `.glb` card, flat fallback.
3. **MCP + API:** `create_ar_scene` & co., guest scenes, lazy `.mind` compile on first view.
4. **Launch:** an "AR posters" section on the landing page (as a NEW side box, the changeable link stays the main message), SEO pages `/en/ar-poster` + `/de/ar-plakat`, re-publish to the MCP registry, Glama, awesome lists.

## Next stop: AR games

After QAR, AR games: several artworks or posters in a city, a gallery or a book, each scan unlocks the next part (like osct does for Kévin Bray's book). Builds on the same scene model: a game = several scenes + progress + a finale. Gets its own plan once QAR phase 1 runs on real posters.

## Open questions

- Name on the page: "QAR" or plain "AR poster"?
- How prominent should the scutoons/osct links be in the scanner footer?
- Webspace and traffic limits on all-inkl: how much video can we host before a CDN is needed?
- Later: AI "bring this image to life" (image-to-video) as a Pro feature?
