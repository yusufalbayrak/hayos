import os
from fontTools.fontBuilder import FontBuilder
from fontTools.pens.ttGlyphPen import TTGlyphPen

OUT = os.path.join(os.path.dirname(__file__), 'icon-test.ttf')


def square():
    pen = TTGlyphPen(None)
    pen.moveTo((100, 100))
    pen.lineTo((900, 100))
    pen.lineTo((900, 900))
    pen.lineTo((100, 900))
    pen.closePath()
    return pen.glyph()


def triangle():
    pen = TTGlyphPen(None)
    pen.moveTo((500, 900))
    pen.lineTo((900, 100))
    pen.lineTo((100, 100))
    pen.closePath()
    return pen.glyph()


fb = FontBuilder(1000, isTTF=True)
fb.setupGlyphOrder(['.notdef', 'icon-square', 'icon-triangle'])
fb.setupCharacterMap({0xE900: 'icon-square', 0xE901: 'icon-triangle'})
fb.setupGlyf({'.notdef': TTGlyphPen(None).glyph(), 'icon-square': square(), 'icon-triangle': triangle()})
fb.setupHorizontalMetrics({'.notdef': (1000, 0), 'icon-square': (1000, 100), 'icon-triangle': (1000, 100)})
fb.setupHorizontalHeader(ascent=800, descent=-200)
fb.setupNameTable({'familyName': 'TestIkon', 'styleName': 'Regular'})
fb.setupOS2()
fb.setupPost()
fb.save(OUT)
print(OUT, os.path.getsize(OUT))
