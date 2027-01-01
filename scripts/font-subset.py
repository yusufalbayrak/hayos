#!/usr/bin/env python3
"""font-subset.py — woff2/ttf fontu karakter setine gore kirpar (FontPipeline CLI).

Kullanim:
  python3 scripts/font-subset.py <kaynak.ttf|.woff2|.otf> \
      [--text "Türkçe karakterli örnek metin"] [--text-file words.txt] \
      [--html-file sayfa.html] [--charset-file chars.txt] \
      [--out cikti.woff2] [--list-charset]

Varsayilan karakter seti: ASCII + Turkce (latin-ext) harfler + yaygin noktalama
(FontPipeline::defaultCharset() ile ayni). --html-file verilirse HTML etiketleri
ve script/style bloklari atilip yalniz gorunur metnin karakterleri alinir.
Cikti her zaman woff2'dir (brotli gerekir). fontTools yoksa kurulum ipucu basar.
"""
import argparse
import os
import re
import sys

DEFAULT_CHARSET = (
    "".join(chr(c) for c in range(32, 127))
    + "ÇĞİÖŞÜçğıöşüÂâÎîÛû"
)


def strip_html(html: str) -> str:
    html = re.sub(r"(?is)<(script|style)\b[^>]*>.*?</\1>", " ", html)
    html = re.sub(r"(?s)<[^>]+>", " ", html)
    return re.sub(r"\s+", " ", html)


def main() -> int:
    ap = argparse.ArgumentParser(description="woff2 font subset (Turkce latin-ext varsayilan)")
    ap.add_argument("source", nargs="?", help="kaynak font dosyasi (.ttf/.otf/.woff2)")
    ap.add_argument("--out", help="cikti woff2 yolu (varsayilan <ad>-subset.woff2)")
    ap.add_argument("--text", help="kullanilacak harfleri iceren ornek metin")
    ap.add_argument("--text-file", help="ornek metin dosyasi")
    ap.add_argument("--html-file", help="HTML dosyasi: gorunur metin karakterleri alinir")
    ap.add_argument("--charset-file", help="karakter listesi dosyasi (satirlar birlestirilir)")
    ap.add_argument("--list-charset", action="store_true", help="varsayilan karakter setini yazdir")
    args = ap.parse_args()

    if args.list_charset:
        print(DEFAULT_CHARSET)
        return 0
    if not args.source:
        ap.print_usage()
        print("hata: kaynak font dosyasi gerekli", file=sys.stderr)
        return 2
    if not os.path.isfile(args.source):
        print(f"hata: dosya yok: {args.source}", file=sys.stderr)
        return 2

    try:
        from fontTools import subset
        from fontTools.ttLib import TTFont
    except ImportError:
        print(
            "hata: fontTools/brotli kurulu degil.\n"
            "  python3 -m pip install --user fonttools brotli\n"
            "kurduktan sonra komutu tekrar calistirin.",
            file=sys.stderr,
        )
        return 2

    text = ""
    if args.text:
        text += args.text
    if args.text_file:
        text += open(args.text_file, encoding="utf-8").read()
    if args.html_file:
        text += strip_html(open(args.html_file, encoding="utf-8").read())
    if args.charset_file:
        text += open(args.charset_file, encoding="utf-8").read()

    charset = DEFAULT_CHARSET if not text.strip() else "".join(sorted(set(text + " ")))
    unicodes = sorted({ord(ch) for ch in charset if ord(ch) >= 32})

    out = args.out or os.path.splitext(args.source)[0] + "-subset.woff2"
    in_bytes = os.path.getsize(args.source)

    font = TTFont(args.source)
    opts = subset.Options()
    opts.flavor = "woff2"
    opts.layout_features = ["*"]
    opts.name_IDs = ["*"]
    opts.notdef_outline = True
    opts.recalc_bounds = True
    opts.drop_tables += ["DSIG"]
    sub = subset.Subsetter(options=opts)
    sub.populate(unicodes=unicodes)
    sub.subset(font)
    os.makedirs(os.path.dirname(os.path.abspath(out)), exist_ok=True)
    font.flavor = "woff2"
    font.save(out)

    out_bytes = os.path.getsize(out)
    print(
        f"kaynak: {args.source} ({in_bytes:,.0f} B) -> {out} ({out_bytes:,.0f} B), "
        f"karakter: {len(unicodes)}, kazanc: %{100 * (1 - out_bytes / in_bytes):.1f}"
    )
    return 0


if __name__ == "__main__":
    sys.exit(main())
