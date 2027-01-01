#!/usr/bin/env python3
"""icon-font-to-sprite.py — ikon fontlarini SVG sembol sprite'ina cevirir (IconSpritePipeline CLI).

Iki alt komut:

  inspect <key>=<font> [<key>=<font> ...]
      Her font icin cmap kod noktalari, unitsPerEm/ascent ve PUA orani (ikon
      fontu tespiti icin) JSON olarak stdout'a basilir.

  sprite <job.json>
      job.json: {"out": "<sprite.svg yolu>", "fonts": {"<key>": {"file": "...",
      "codepoints": ["e204", "f005"]}}}. Istenen gliflerin SVG path'lerini
      cikarir, sprite'i yazar ve eslemeyi JSON olarak stdout'a basar:
      {"<key>": {"unitsPerEm": 1024, "ascent": 960, "symbols": {"e204":
      {"id": "ic-the7-e204", "d": "M...", "advance": 1024}}}}.

fontTools + brotli gerekir (woff2 icin). Yoksa cikis kodu 3 ve stderr'e kurulum
ipucu basilir; PHP tarafi bu durumda ikon cevrimini atlar.
"""
import json
import os
import sys

PUA_MIN, PUA_MAX = 0xE000, 0xF8FF


def load_font(path):
    from fontTools.ttLib import TTFont

    return TTFont(path)


def cmd_inspect(args):
    out = {}
    for arg in args:
        if "=" not in arg:
            print("hata: beklenen key=font yolu: %s" % arg, file=sys.stderr)
            return 2
        key, path = arg.split("=", 1)
        if not os.path.isfile(path):
            out[key] = {"error": "dosya yok"}
            continue
        try:
            font = load_font(path)
            cmap = font.getBestCmap() or {}
            cmap_set = sorted(cmap.keys())
            pua = sum(1 for c in cmap_set if PUA_MIN <= c <= PUA_MAX or c >= 0xF0000)
            out[key] = {
                "unitsPerEm": int(font["head"].unitsPerEm),
                "ascent": int(font["hhea"].ascent) if "hhea" in font else int(font["head"].unitsPerEm),
                "descent": int(font["hhea"].descent) if "hhea" in font else 0,
                "glyphCount": len(cmap_set),
                "puaRatio": round(pua / max(1, len(cmap_set)), 3),
                "cmap": cmap_set,
            }
        except Exception as exc:  # bozuk font: PHP tarafi atlar
            out[key] = {"error": "%s: %s" % (type(exc).__name__, exc)}
    print(json.dumps(out))
    return 0


def cmd_sprite(job_path):
    from fontTools.pens.svgPathPen import SVGPathPen

    with open(job_path, encoding="utf-8") as fh:
        job = json.load(fh)
    out_svg = job["out"]
    result = {}
    symbols = []
    for key, spec in (job.get("fonts") or {}).items():
        path = spec.get("file")
        if not path or not os.path.isfile(path):
            result[key] = {"error": "dosya yok"}
            continue
        try:
            font = load_font(path)
            cmap = font.getBestCmap() or {}
            glyph_set = font.getGlyphSet()
            upm = int(font["head"].unitsPerEm)
            ascent = int(font["hhea"].ascent) if "hhea" in font else upm
            hmtx = font["hmtx"] if "hmtx" in font else None
            syms = {}
            for cp_hex in spec.get("codepoints") or []:
                cp = int(cp_hex, 16)
                gname = cmap.get(cp)
                if not gname:
                    continue
                pen = SVGPathPen(glyph_set)
                glyph_set[gname].draw(pen)
                d = pen.getCommands()
                if not d:
                    continue
                adv = upm
                if hmtx is not None and gname in hmtx.metrics:
                    adv = int(hmtx.metrics[gname][0]) or upm
                sid = "ic-%s-%s" % (key, format(cp, "x"))
                syms[format(cp, "x")] = {"id": sid, "d": d, "advance": adv}
                symbols.append((sid, adv, upm, ascent, d))
            result[key] = {"unitsPerEm": upm, "ascent": ascent, "symbols": syms}
        except Exception as exc:
            result[key] = {"error": "%s: %s" % (type(exc).__name__, exc)}

    parts = ['<svg xmlns="http://www.w3.org/2000/svg">']
    groups = []
    x = 0
    for sid, adv, upm, ascent, d in symbols:
        # SVG "stack": her ikon kendi x araliginda; <view> o araligi gosterir.
        # mask-image: url(sprite.svg#<id>) bu gorunume baglanir. <symbol> +
        # fragment Chromium'da maskede cizilmiyor, view stack ciziliyor.
        parts.append('<view id="%s" viewBox="%d 0 %d %d"/>' % (sid, x, adv, upm))
        groups.append(
            '<g transform="translate(%d,0)"><path transform="translate(0,%d) scale(1,-1)" d="%s"/></g>'
            % (x, ascent, d)
        )
        x += adv
    parts.extend(groups)
    parts.append("</svg>")
    svg = "".join(parts)
    os.makedirs(os.path.dirname(out_svg), exist_ok=True)
    with open(out_svg, "w", encoding="utf-8") as fh:
        fh.write(svg)
    print(json.dumps(result))
    return 0


def main():
    if len(sys.argv) < 2 or sys.argv[1] not in ("inspect", "sprite"):
        print(__doc__, file=sys.stderr)
        return 2
    try:
        import fontTools  # noqa: F401
    except ImportError:
        print("hata: fontTools kurulu degil (python3 -m pip install --user fonttools brotli)", file=sys.stderr)
        return 3
    if sys.argv[1] == "inspect":
        return cmd_inspect(sys.argv[2:])
    if len(sys.argv) < 3:
        print("hata: job.json gerekli", file=sys.stderr)
        return 2
    return cmd_sprite(sys.argv[2])


if __name__ == "__main__":
    sys.exit(main())
