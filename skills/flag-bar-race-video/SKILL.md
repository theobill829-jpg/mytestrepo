---
name: flag-bar-race-video
description: Make animated "bar chart race" videos in a clean editorial style - cream background, rounded pill bars in each country's national colour ending in a round flag, values like "850,785 people", a big rolling year counter with a timeline underline, a cut-out hero image, brand footer and source credit, medals and a "NEW #1" badge on the final frame. Portrait 1080x1350 MP4 for Instagram/TikTok/Shorts. Use this whenever the user wants a ranking-over-time video, a bar race, "where X live 1990-2024", diaspora/migration/population/GDP/medal-count rankings animated by year, "top 16 countries over time", or says "make a video like this bar race", even if they don't say "bar chart race".
---

# Flag bar-race video

Learned from a reference video ("Where Moroccans Live 1990–2024", 154 s, 1080x1350, 24 fps). The bundled
renderer reproduces that look; your job is mostly to get good data and a good config into it.

## What the style is (so you can keep it consistent)

- **Canvas**: 1080x1350 portrait, flat cream `#F4EDDB`, no gradients, no gridlines, no axis.
- **Header**: heavy title (DejaVu Sans Bold ~46px) + the subject's flag as a small rounded rectangle; grey subtitle with the year range.
- **Rows**: top 16, 66 px pitch. Grey rank numbers on the left. Each bar is a full-radius pill in the entity's *national colour* (France blue, Spain red, Netherlands orange, Germany/Belgium near-black…), not a random palette. A circular flag with a white ring caps the bar's end.
- **Labels**: the name sits in white inside the bar when it fits; otherwise it follows the value in dark grey. The value is bold, with thousands separators and a unit ("people").
- **Scale**: bars are scaled to the current leader (the leader is always ~605 px), so the race reads as relative share. Rank swaps glide; rising bars draw over falling ones.
- **Year**: huge (96px) dark year bottom-right. When the year changes, the changed digits roll up like an odometer (~0.35 s). A thin underline below it fills as a progress bar across the whole timeline.
- **Hero image**: a cut-out photo (transparent PNG) relevant to the topic, such as a plane for migration, sitting above the year with a soft blurred ground shadow.
- **Footer**: round logo + channel name/handle at the bottom left; a small grey photo credit plus "Source: …" right-aligned.
- **Ending**: the last year holds ~5 s. Ranks 1-3 become gold/silver/bronze medals. If the leader changed since the start, a yellow "NEW #1" pill appears inside the leader's bar.
- **Pacing**: ~4.4 s per year, values interpolated every frame (the counters tick continuously). Background music, no voiceover.

## Workflow

1. **Get the data.** You need one number per entity per year. Sparse years are fine (e.g. UN data every 5 years): the script fills the gaps linearly, which is what the reference did. Use a real, citable source and put it in `source`. Never invent numbers. If the user gives none, find the dataset or ask. Keep more than 16 entities when you can, so new countries can climb into the list.
2. **Write the CSV.** Use either the long format `year,name,value` or the wide format (first column `year`, one column per entity). See `assets/example_data.csv`.
3. **Write the config JSON.** Copy `assets/example_config.json`. Key fields:
   - `title`, `title_flag` (ISO 3166-1 alpha-2, lowercase), `subtitle`, `unit` (`""` for none)
   - `entities`: `{"France": {"flag": "fr", "color": "#0053a2", "label": "France"}}`. `color` is optional, since a built-in national-colour table covers ~60 countries. Set it yourself for anything missing, or when two neighbours in the ranking would look identical.
   - `top_n` (16 default), `seconds_per_period` (4.4), `end_hold` (5)
   - `hero_image` (transparent PNG, relative to the config), `brand_name`, `brand_handle`, `brand_logo`, `credit`, `source`
   - Non-country entities (cities, companies) work too: give `flag: null` and a `color`, and they get a grey disc. Or point the code at a sub-national flag that flag-icons has (e.g. `gb-sct`).
4. **Preview stills before rendering.** It's fast, and it catches label overlaps and bad colours:
   ```bash
   python scripts/render_race.py --data data.csv --config config.json --preview 2006.5 --out mid.png
   python scripts/render_race.py --data data.csv --config config.json --preview -1 --out end.png
   ```
   Look at them. Check that long names don't run past x≈1040 and that the hero doesn't cover rows 11-16 text. Move it with `hero_box` [x0,y0,x1,y1] if it does.
5. **Render.** It runs at roughly 2x real time. Use `--max-seconds 15` for a quick draft:
   ```bash
   python scripts/render_race.py --data data.csv --config config.json --out race.mp4 [--audio music.mp3]
   ```
   Music is trimmed to the video and faded out over the last 2 s. Only use music the user has rights to.

Requirements: Python 3 with Pillow, numpy and `cairosvg` (`pip install cairosvg`), plus `ffmpeg`. Flags are fetched once from
`raw.githubusercontent.com/lipis/flag-icons` and cached in `~/.cache/flag-bar-race/flags`.

## Judgment calls

- **Length**: 4.4 s/year suits 30+ years (~2.5 min). For short ranges, raise `seconds_per_period` so the video lasts at least ~30 s. For very long ranges, lower it to about 2.5.
- **Hero image**: don't use a photo you don't have the rights to. Ask the user for one, or use a CC0/public-domain cut-out and credit it in `credit`, as the reference does.
- **Titles**: use short, plain statements ("Where Moroccans Live"). The flag after the title does the rest.
- **Don't recolour into a theme palette.** National colours are what make the bars readable at a glance.
