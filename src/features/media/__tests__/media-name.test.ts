import { describe, test, expect } from "vitest"
import { fileNameOnly } from "../media-page"

// Regresyon: medya dialogu `orig_name` DB'ye yazar (media_save.php:15) ve DB'de
// deger YUKLENEN DOSYANIN TAM ADIDIR (media_upload.php:38, $f['name']).
// Once `titleOnly()` uzantiyi kesiyordu: dialog her acilista "degisiklik var"
// saniyor, `commit()` uzantisiz POST atiyor ve kullanicinin dosya adindan
// uzanti kayboluyordu. `changed()` bu yuzden baseline ile ayni sozlesmeyi
// kullanmali: yol temizlenir, uzanti korunur.
describe("medya dosya adi (uzanti korunur)", () => {
  test("uzantiyi kesmez", () => {
    expect(fileNameOnly("tatli-foto.jpg")).toBe("tatli-foto.jpg")
    expect(fileNameOnly("kapak.png")).toBe("kapak.png")
    expect(fileNameOnly("rapor.pdf")).toBe("rapor.pdf")
  })

  test("yolu temizler, uzantiyi korur", () => {
    expect(fileNameOnly("uploads/2026/kapak-kod.jpg")).toBe("kapak-kod.jpg")
    expect(fileNameOnly("/a/b/c/foto.webp")).toBe("foto.webp")
  })

  test("uzantisiz ada dokunmaz", () => {
    expect(fileNameOnly("klasor-dosya")).toBe("klasor-dosya")
    expect(fileNameOnly("")).toBe("")
  })

  test("cift uzanti korunur (sonuncusu haricinde hepsi)", () => {
    // "arsiv.tar.gz" -> son nokta "gz" oncesinde; koymayla sonluk korunur
    expect(fileNameOnly("arsiv.tar.gz")).toBe("arsiv.tar.gz")
  })

  test("dialog acilisa degisiklik sayilmaz (changed() sozlesmesi)", () => {
    // media-page.tsx:603 changed() -> fileNameOnly(baseline.orig_name || baseline.filename)
    // name state'i setName(fileNameOnly(...)) ile ayni fonksiyondan gecirilir,
    // bu yuzden acilista daima esittir.
    const baselineOrigName = "tatli-foto.jpg"
    const baselineFilename = "a1b2c3.jpg"
    const nameState = fileNameOnly(baselineOrigName || baselineFilename)
    expect(nameState).toBe(fileNameOnly(baselineOrigName || baselineFilename))
    expect(nameState).not.toBe("tatli-foto") // eski (bozuk) davranis
  })
})
