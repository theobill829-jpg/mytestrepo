#!/usr/bin/env python3
"""Render a flag bar-chart-race video (cream editorial style, 1080x1350 portrait).

Usage:
  python render_race.py --data data.csv --config config.json --out race.mp4
  python render_race.py ... --preview 2006.5 --out frame.png     # one still for checking
  python render_race.py ... --audio music.mp3                    # add background music

Data CSV: long format (year,name,value) or wide format (first column year, one column per entity).
Missing years are filled by linear interpolation (e.g. 5-yearly UN data -> every year).
Needs: Pillow, numpy, cairosvg, ffmpeg on PATH. Flags come from lipis/flag-icons on GitHub (cached).
"""
import argparse, csv, json, math, os, subprocess, sys, urllib.request
from io import BytesIO
from PIL import Image, ImageDraw, ImageFilter, ImageFont

W, H = 1080, 1350
BG = (244, 237, 219)
INK = (43, 43, 43)
INK2 = (58, 58, 58)
GREY = (124, 125, 117)
CACHE = os.path.expanduser("~/.cache/flag-bar-race/flags")
FLAG_URL = "https://raw.githubusercontent.com/lipis/flag-icons/main/flags/{ratio}/{code}.svg"

# National "team" colours used for bars when the config gives none (matches the reference look).
NATIONAL = {
    "fr": "#0053a2", "es": "#c5091b", "it": "#0c873e", "nl": "#fe7f00", "il": "#0036b8",
    "be": "#1e1e1e", "de": "#262626", "ca": "#d52b1e", "ch": "#d52b1e", "tn": "#e70013",
    "se": "#006aa7", "dk": "#c8102e", "no": "#ba0c2f", "ly": "#1e1e1e", "ae": "#00732f",
    "sn": "#00853f", "tr": "#e30a17", "ua": "#0057b7", "us": "#1f3a93", "gb": "#012169",
    "ma": "#c1272d", "dz": "#006233", "eg": "#ce1126", "sa": "#006c35", "qa": "#8a1538",
    "pt": "#046a38", "br": "#009c3b", "ar": "#6cace4", "mx": "#006847", "in": "#ff9933",
    "cn": "#de2910", "jp": "#bc002d", "kr": "#003478", "au": "#00843d", "nz": "#000000",
    "ru": "#0039a6", "pl": "#dc143c", "ie": "#169b62", "at": "#ed2939", "gr": "#0d5eaf",
    "ng": "#008751", "za": "#007a4d", "pk": "#01411c", "bd": "#006a4e", "ph": "#0038a8",
    "id": "#ce1126", "vn": "#da251d", "th": "#2d2a4a", "co": "#fcd116", "ve": "#cf142b",
    "gi": "#da000c", "lb": "#ed1c24", "jo": "#007a3d", "kw": "#007a3d", "om": "#db161b",
    "bh": "#ce1126", "fi": "#002f6c", "hu": "#477050", "ro": "#002b7f", "cz": "#11457e",
}


def font(cands, size):
    for c in cands:
        try:
            return ImageFont.truetype(c, size)
        except OSError:
            continue
    return ImageFont.load_default(size)


HEAVY = ["/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf", "DejaVuSans-Bold.ttf", "Verdana Bold.ttf", "arialbd.ttf"]
BOLD = ["/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf", "LiberationSans-Bold.ttf", "Arial Bold.ttf", "arialbd.ttf",
        "/usr/share/fonts/opentype/inter/Inter-Bold.otf"]
REG = ["/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf", "LiberationSans-Regular.ttf", "arial.ttf",
       "/usr/share/fonts/opentype/inter/Inter-Regular.otf"]


def flag_png(code, ratio, px_h):
    """Rasterise a flag-icons SVG (ratio '1x1' or '4x3') to an RGBA image of height px_h."""
    import cairosvg
    os.makedirs(CACHE, exist_ok=True)
    path = os.path.join(CACHE, f"{ratio}_{code}.svg")
    if not os.path.exists(path):
        try:
            data = urllib.request.urlopen(FLAG_URL.format(ratio=ratio, code=code), timeout=30).read()
        except Exception as e:
            print(f"warning: no flag for '{code}' ({e}); using a grey disc", file=sys.stderr)
            return None
        open(path, "wb").write(data)
    w = px_h if ratio == "1x1" else round(px_h * 4 / 3)
    png = cairosvg.svg2png(url=path, output_width=w * 2, output_height=px_h * 2)
    return Image.open(BytesIO(png)).convert("RGBA").resize((w, px_h), Image.LANCZOS)


def circle_flag(code, d, ring=3):
    ss = 4
    big = d * ss
    img = Image.new("RGBA", (big, big), (0, 0, 0, 0))
    dr = ImageDraw.Draw(img)
    dr.ellipse((0, 0, big - 1, big - 1), fill=(255, 255, 255, 255))
    dr.ellipse((0, 0, big - 1, big - 1), outline=(0, 0, 0, 40), width=ss)
    inner = big - 2 * ring * ss
    f = flag_png(code, "1x1", inner // ss) if code else None
    if f is None:
        f = Image.new("RGBA", (inner // ss, inner // ss), (170, 170, 170, 255))
    f = f.resize((inner, inner), Image.LANCZOS)
    mask = Image.new("L", (inner, inner), 0)
    ImageDraw.Draw(mask).ellipse((0, 0, inner - 1, inner - 1), fill=255)
    img.paste(f, (ring * ss, ring * ss), mask)
    return img.resize((d, d), Image.LANCZOS)


def hex2rgb(h):
    h = h.lstrip("#")
    return tuple(int(h[i:i + 2], 16) for i in (0, 2, 4))


def load_data(path):
    rows = list(csv.reader(open(path, newline="", encoding="utf-8-sig")))
    head = [c.strip().lower() for c in rows[0]]
    series = {}
    if {"year", "name", "value"} <= set(head):
        iy, i_n, iv = head.index("year"), head.index("name"), head.index("value")
        for r in rows[1:]:
            if r and r[iv].strip():
                series.setdefault(r[i_n].strip(), {})[int(float(r[iy]))] = float(r[iv].replace(",", ""))
    else:
        names = [c.strip() for c in rows[0][1:]]
        for r in rows[1:]:
            if not r:
                continue
            y = int(float(r[0]))
            for n, v in zip(names, r[1:]):
                if v.strip():
                    series.setdefault(n, {})[y] = float(v.replace(",", ""))
    years = sorted({y for s in series.values() for y in s})
    full = list(range(years[0], years[-1] + 1))
    out = {}
    for n, s in series.items():
        ks = sorted(s)
        vals = []
        for y in full:
            if y in s:
                vals.append(s[y])
            elif y < ks[0] or y > ks[-1]:
                vals.append(0.0)
            else:
                a = max(k for k in ks if k < y)
                b = min(k for k in ks if k > y)
                vals.append(s[a] + (s[b] - s[a]) * (y - a) / (b - a))
        out[n] = vals
    return full, out


def ease_out(p):
    return 1 - (1 - p) ** 3


class Race:
    def __init__(self, cfg, years, data, fps):
        self.cfg, self.years, self.data, self.fps = cfg, years, data, fps
        self.N = cfg.get("top_n", 16)
        self.spp = cfg.get("seconds_per_period", 4.4)
        self.hold = cfg.get("end_hold", 5.0)
        self.unit = cfg.get("unit", "people")
        self.anim = (len(years) - 1) * self.spp
        self.total = self.anim + self.hold
        ent = cfg.get("entities", {})
        self.meta = {}
        for n in data:
            e = ent.get(n, {})
            code = e.get("flag")
            col = e.get("color") or NATIONAL.get(code or "", "#555555")
            self.meta[n] = dict(code=code, color=hex2rgb(col), label=e.get("label", n))
        self.row0, self.pitch, self.bar_h, self.x0, self.max_w = 172, 66, 46, 85, 605
        if self.N != 16:  # keep the list inside the same vertical band
            self.pitch = int(66 * 16 / self.N)
            self.bar_h = int(self.pitch * 0.7)
        self.flag_d = self.bar_h + 6
        self.flags = {n: circle_flag(m["code"], self.flag_d) for n, m in self.meta.items()}
        self.f_val = font(BOLD, 26 if self.N >= 14 else 30)
        self.f_name = font(BOLD, 26 if self.N >= 14 else 30)
        self.f_rank = font(BOLD, 24)
        self.f_year = font(HEAVY, 96)
        self.f_badge = font(BOLD, 15)
        self.static = self.build_static()
        self.pos = {}
        self.leader0 = self.ranking(0.0)[0][0]

    # ---- static layer -------------------------------------------------
    def build_static(self):
        c = self.cfg
        img = Image.new("RGBA", (W, H), BG + (255,))
        d = ImageDraw.Draw(img)
        ft = font(HEAVY, 46)
        title = c.get("title", "")
        d.text((40, 88), title, font=ft, fill=(26, 26, 26), anchor="ls")
        if c.get("title_flag"):
            tf = flag_png(c["title_flag"], "4x3", 44)
            if tf:
                m = Image.new("L", tf.size, 0)
                ImageDraw.Draw(m).rounded_rectangle((0, 0, tf.size[0] - 1, tf.size[1] - 1), 5, fill=255)
                img.paste(tf, (int(40 + d.textlength(title, font=ft) + 12), 46), m)
        d.text((40, 120), c.get("subtitle", ""), font=font(REG, 24), fill=(110, 110, 105), anchor="ls")
        if c.get("hero_image"):
            hero = Image.open(c["hero_image"]).convert("RGBA")
            box = c.get("hero_box", [570, 790, 1045, 1115])
            bw, bh = box[2] - box[0], box[3] - box[1]
            s = min(bw / hero.width, bh / hero.height)
            hero = hero.resize((int(hero.width * s), int(hero.height * s)), Image.LANCZOS)
            sh = Image.new("RGBA", (W, H), (0, 0, 0, 0))
            cx, cy = (box[0] + box[2]) // 2, box[3] + 2
            ImageDraw.Draw(sh).ellipse((cx - 215, cy - 14, cx + 215, cy + 14), fill=(60, 50, 40, 120))
            img.alpha_composite(sh.filter(ImageFilter.GaussianBlur(10)))
            img.alpha_composite(hero, (box[0] + (bw - hero.width) // 2, box[3] - hero.height))
        # footer
        if c.get("brand_logo"):
            lg = Image.open(c["brand_logo"]).convert("RGBA").resize((44, 44), Image.LANCZOS)
            m = Image.new("L", (44, 44), 0)
            ImageDraw.Draw(m).ellipse((0, 0, 43, 43), fill=255)
            img.paste(lg, (40, 1290), m)
        elif c.get("brand_name"):
            d.ellipse((40, 1290, 84, 1334), fill=(40, 80, 140))
            d.text((62, 1312), c["brand_name"][:1], font=font(BOLD, 22), fill="white", anchor="mm")
        if c.get("brand_name"):
            d.text((96, 1314), c["brand_name"], font=font(BOLD, 20), fill=(26, 26, 26), anchor="ls")
        if c.get("brand_handle"):
            d.text((96, 1336), c["brand_handle"], font=font(REG, 16), fill=(120, 120, 115), anchor="ls")
        if c.get("credit"):
            d.text((1040, 1307), c["credit"], font=font(REG, 15), fill=(172, 166, 159), anchor="rs")
        if c.get("source"):
            d.text((1040, 1333), c["source"], font=font(REG, 19), fill=(105, 105, 100), anchor="rs")
        return img

    # ---- dynamics -----------------------------------------------------
    def values_at(self, t):
        u = min(max(t, 0), self.anim) / self.spp
        i = min(int(u), len(self.years) - 2) if len(self.years) > 1 else 0
        f = u - i
        return {n: (v[i] + (v[i + 1] - v[i]) * f) if len(v) > 1 else v[0] for n, v in self.data.items()}

    def ranking(self, t):
        vals = self.values_at(t)
        return sorted(vals.items(), key=lambda kv: -kv[1])

    def year_state(self, t):
        u = min(max(t, 0), self.anim) / self.spp + 1e-6
        i = min(int(u), len(self.years) - 1)
        since = (u - i) * self.spp if t < self.anim else t - self.anim
        return self.years[i], (self.years[i - 1] if i > 0 else None), since

    def step_positions(self, rank):
        k = 1 - math.exp(-(1 / self.fps) / 0.11)
        for r, (n, _) in enumerate(rank):
            if n not in self.pos:
                self.pos[n] = float(r)
            self.pos[n] += (r - self.pos[n]) * k

    # ---- drawing ------------------------------------------------------
    def draw_row(self, d, img, n, v, vmax, y, final_badge):
        m = self.meta[n]
        h, r = self.bar_h, self.flag_d // 2
        w = max(h, (v / vmax) * self.max_w if vmax > 0 else h)
        x0 = self.x0
        if w > h * 0.95:
            d.rounded_rectangle((x0, y - h / 2, x0 + w, y + h / 2), radius=h / 2, fill=m["color"])
        fx = max(x0 + w - r, x0 + r - 17)
        img.alpha_composite(self.flags[n], (int(fx - r), int(y - r)))
        label, val = m["label"], f"{int(round(v)):,} {self.unit}".strip()
        inside = w - self.flag_d - 24 >= d.textlength(label, font=self.f_name)
        if inside:
            d.text((x0 + 14, y), label, font=self.f_name, fill="white", anchor="lm")
        tx = fx + r + 9
        d.text((tx, y), val, font=self.f_val, fill=INK, anchor="lm")
        if not inside:
            d.text((tx + d.textlength(val, font=self.f_val) + 10, y), label, font=self.f_name, fill=INK2, anchor="lm")
        if final_badge:
            bw = d.textlength("NEW #1", font=self.f_badge) + 18
            bx = fx - r - bw + 8
            d.rounded_rectangle((bx, y - 10, bx + bw, y + 10), radius=10, fill=(246, 197, 24))
            d.text((bx + bw / 2, y + 1), "NEW #1", font=self.f_badge, fill=(30, 30, 30), anchor="mm")

    def medal(self, d, cx, cy, col):
        d.polygon([(cx - 9, cy - 16), (cx - 2, cy - 16), (cx + 3, cy - 3), (cx - 4, cy - 3)], fill=(70, 110, 200))
        d.polygon([(cx + 9, cy - 16), (cx + 2, cy - 16), (cx - 3, cy - 3), (cx + 4, cy - 3)], fill=(200, 60, 60))
        d.ellipse((cx - 10, cy - 6, cx + 10, cy + 14), fill=col, outline=(120, 90, 30), width=1)

    def draw_year(self, img, t):
        year, prev, since = self.year_state(t)
        box = (760, 1125, 1040, 1222)
        layer = Image.new("RGBA", (box[2] - box[0], box[3] - box[1]), (0, 0, 0, 0))
        d = ImageDraw.Draw(layer)
        s, ps = str(year), str(prev) if prev is not None else None
        p = ease_out(min(since / 0.35, 1.0)) if ps and since < 0.35 else 1.0
        right = layer.width - 6
        x = right - d.textlength(s, font=self.f_year)
        base = layer.height - 6
        for i, ch in enumerate(s):
            cx = x + d.textlength(s[:i], font=self.f_year)
            if ps and len(ps) == len(s) and ps[i] != ch and p < 1:
                off = layer.height * p
                d.text((cx, base - off), ps[i], font=self.f_year, fill=INK, anchor="ls")
                d.text((cx, base + layer.height - off), ch, font=self.f_year, fill=INK, anchor="ls")
            else:
                d.text((cx, base), ch, font=self.f_year, fill=INK, anchor="ls")
        img.alpha_composite(layer, (box[0], box[1]))
        dd = ImageDraw.Draw(img)
        prog = min(max(t / self.anim, 0), 1) if self.anim else 1
        dd.rounded_rectangle((762, 1229, 1036, 1233), radius=2, fill=(210, 203, 192))
        if prog > 0:
            dd.rounded_rectangle((762, 1229, 762 + 274 * prog, 1233), radius=2, fill=(47, 47, 47))

    def frame(self, t):
        rank = self.ranking(t)
        self.step_positions(rank)
        vals = dict(rank)
        vmax = rank[0][1] or 1
        final = t >= self.anim
        img = self.static.copy()
        d = ImageDraw.Draw(img)
        for i in range(self.N):
            y = self.row0 + i * self.pitch
            if final and i < 3:
                self.medal(d, 40, y, [(232, 185, 35), (192, 192, 192), (205, 127, 50)][i])
            else:
                d.text((40, y), str(i + 1), font=self.f_rank, fill=GREY, anchor="mm")
        # draw lower rows first so rising bars pass over falling ones
        order = sorted((n for n in vals if self.pos.get(n, 99) < self.N), key=lambda n: -self.pos[n])
        for n in order:
            p = self.pos[n]
            y = self.row0 + p * self.pitch
            alpha = min(max(self.N - p, 0), 1)
            badge = final and n == rank[0][0] and n != self.leader0
            if alpha >= 0.999:
                self.draw_row(d, img, n, vals[n], vmax, y, badge)
            else:
                layer = Image.new("RGBA", (W, H), (0, 0, 0, 0))
                self.draw_row(ImageDraw.Draw(layer), layer, n, vals[n], vmax, y, badge)
                a = layer.getchannel("A").point(lambda q: int(q * alpha))
                layer.putalpha(a)
                img.alpha_composite(layer)
                d = ImageDraw.Draw(img)
        self.draw_year(img, t)
        return img.convert("RGB")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--data", required=True)
    ap.add_argument("--config", required=True)
    ap.add_argument("--out", required=True)
    ap.add_argument("--fps", type=int, default=24)
    ap.add_argument("--preview", type=float, help="render one PNG at this year (e.g. 2006.5) or 'end' via -1")
    ap.add_argument("--max-seconds", type=float, help="render only the first N seconds (drafts)")
    ap.add_argument("--audio", help="background music file; faded out at the end")
    a = ap.parse_args()
    cfg = json.load(open(a.config, encoding="utf-8"))
    base = os.path.dirname(os.path.abspath(a.config))
    for k in ("hero_image", "brand_logo"):
        if cfg.get(k) and not os.path.isabs(cfg[k]):
            cfg[k] = os.path.join(base, cfg[k])
    years, data = load_data(a.data)
    race = Race(cfg, years, data, a.fps)

    if a.preview is not None:
        t = race.total if a.preview < 0 else (a.preview - years[0]) * race.spp
        race.pos = {n: float(r) for r, (n, _) in enumerate(race.ranking(t))}
        race.frame(t).save(a.out)
        print(f"wrote {a.out}")
        return

    dur = min(race.total, a.max_seconds or race.total)
    nframes = int(round(dur * a.fps))
    cmd = ["ffmpeg", "-y", "-v", "error", "-f", "rawvideo", "-pix_fmt", "rgb24", "-s", f"{W}x{H}",
           "-r", str(a.fps), "-i", "-"]
    if a.audio:
        cmd += ["-i", a.audio, "-af", f"afade=t=out:st={max(dur - 2, 0):.2f}:d=2", "-c:a", "aac", "-b:a", "192k", "-shortest"]
    cmd += ["-c:v", "libx264", "-pix_fmt", "yuv420p", "-crf", "18", "-preset", "medium", "-movflags", "+faststart", a.out]
    proc = subprocess.Popen(cmd, stdin=subprocess.PIPE)
    for f in range(nframes):
        proc.stdin.write(race.frame(f / a.fps).tobytes())
        if f % (a.fps * 10) == 0:
            print(f"  {f / a.fps:5.1f}s / {dur:.1f}s", file=sys.stderr)
    proc.stdin.close()
    proc.wait()
    print(f"wrote {a.out} ({dur:.1f}s, {nframes} frames)")


if __name__ == "__main__":
    main()
