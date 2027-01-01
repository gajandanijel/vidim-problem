# Vidim problem! — mapa gradskih problema

WordPress plugin za interaktivnu mapu bezbednosnih i komunalnih problema u gradu. Građani prijavljuju probleme preko javne forme (lokacija, tip, opis, fotografija) i potvrđuju tuđe prijave. Moderatori proveravaju svaku prijavu pre objave. Statistika pomaže da se izaberu teme za javne kampanje i obraćanje institucijama.

Plugin je nastao za projekat „Vidim problem!” Zbora mesne zajednice Centar u Pančevu.

*English summary below.*

## Mogućnosti

**Za građane**
- Mapa prijava sa filterima po tipu i periodu, pretragom po ulici i listom koja prati deo mape koji se vidi.
- Grupisanje bliskih tačaka, pa mapa ostaje pregledna i sa stotinama prijava.
- Dugme „I ja vidim ovaj problem”: potvrda postojeće prijave umesto duplikata.
- Dugme „Dodaj svoju fotografiju” u otvorenoj prijavi; fotografija se objavljuje posle provere.
- Dugme „Pošalji Sistemu 48”: posle prijave ista prijava ide i gradskoj službi, mejlom sa fotografijom.
- Linkovi sa filterima (`?tip=rupa-na-kolovozu&period=30`) za deljenje u kampanjama.
- Forma za prijavu:
  - pretraga adrese i izbor mesta na mapi;
  - trenutna lokacija telefona i dugme „Slikaj problem sada”;
  - čitanje lokacije iz fotografije (EXIF);
  - upozorenje kad na istom mestu već postoji prijava istog tipa;
  - smanjivanje fotografije u pregledaču pre slanja.
- Na telefonu se prijava otvara kao panel sa dna ekrana.

**Za administratore i moderatore**
- Svaka prijava čeka proveru pre objave. Moderator može da ispravi lokaciju, tip i opis i da ukloni fotografiju.
- Okvir „Slične prijave u blizini” za prepoznavanje duplikata.
- Uloga „Moderator prijava”: pristup samo prijavama, bez pristupa ostatku sajta.
- Statistika po tipu, mesecu i ulici, i lista najpotvrđenijih prijava.
- Izvoz u CSV, bez ličnih podataka.
- Mejl obaveštenja moderatorima o novim prijavama i građanima o objavi njihove prijave.

**Privatnost**
- Ime i kontakt podnosioca nikad se ne prikazuju javno.
- IP adrese se ne čuvaju, osim kao kratkotrajni heš za zaštitu od spama.
- Iz fotografija se pri čuvanju brišu EXIF podaci, uključujući GPS.
- Leaflet i Leaflet.markercluster deo su plugina, bez spoljnog CDN-a.
- Podloga mape i pretraga adresa: [OpenStreetMap](https://www.openstreetmap.org/).

## Instalacija

1. Sa stranice [Releases](../../releases) preuzmite `mz-mapa-problema.zip`.
   Nemojte koristiti dugme „Code → Download ZIP”: ta arhiva ima drugo ime foldera, pa WordPress ne bi prepoznao nadogradnju.
2. U WordPress-u: Dodaci → Dodaj novi → Otpremi dodatak → Aktiviraj.
3. Napravite stranicu sa shortcode-om `[mz_mapa]` i stranicu sa `[mz_prijava]`.
4. U meniju **Vidim problem! → Podešavanja** upišite adrese tih stranica, mejl za obaveštenja i linkove ka politici privatnosti i pravilima objave.

Nadogradnja: otpremite novi zip i izaberite „Zameni trenutnu verziju otpremljenom”. Podešavanja i prijave ostaju.

### Shortcode-ovi

| Shortcode | Opis |
| --- | --- |
| `[mz_mapa]` | Mapa sa listom prijava. Atributi: `visina="70vh"`, `lista="ne"`, `tip="rupa-na-kolovozu,rasveta"`, `period="30"` (`sve`, `30`, `90`, `godina`), `forma_link="/prijava/"` |
| `[mz_prijava]` | Javna forma za prijavu problema |

### Korišćenje u drugom gradu

Mejl „Sistema 48” u podešavanjima je pančevački: promenite ga ili ostavite prazno da se dugme ne prikazuje. Centar mape, početni zum i dozvoljena oblast menjaju se u podešavanjima. Pojedini tekstovi u formi i naziv grada u pretrazi adresa (`grad` u `includes/frontend.php`) trenutno pominju Pančevo i treba ih prilagoditi.

## Zahtevi

- WordPress 6.0+
- PHP 7.4+
- HTTPS (potreban za lokaciju telefona i kameru u pregledaču)

## Licenca

[GPL-2.0-or-later](LICENSE).

Uključene biblioteke:
- [Leaflet](https://leafletjs.com/) — BSD-2-Clause, licenca u `assets/leaflet/LICENSE-leaflet.txt`;
- [Leaflet.markercluster](https://github.com/Leaflet/Leaflet.markercluster) — MIT, licenca u `assets/leaflet/LICENSE-markercluster.txt`.

Podaci mape © saradnici [OpenStreetMap-a](https://www.openstreetmap.org/copyright), ODbL.

---

## English summary

**Vidim problem!** ("I see a problem!") is a WordPress plugin for a public map of safety and infrastructure problems in a city: potholes, unsecured construction sites, broken street lights and so on.

- Citizens submit reports through a public form with location, type, description and photo. The form offers address search, the phone's current location, a "take a photo now" button, location from photo EXIF, a duplicate warning and in-browser photo resizing.
- Citizens can confirm existing reports ("I see this problem too").
- Citizens can add their own photo to an existing report; it goes live after moderation.
- Every report is moderated before publication. A dedicated "Report moderator" role has access to reports only.
- The map has clustering, type and period filters, search, and shareable filtered links.
- Statistics by type, month and street, plus CSV export, support monthly advocacy campaigns.
- Privacy: reporter contact data is never public, IP addresses are not stored, and EXIF/GPS data is stripped from stored photos.

The interface is in Serbian (Latin script). Install the plugin from the `mz-mapa-problema.zip` file on the Releases page and use the `[mz_mapa]` and `[mz_prijava]` shortcodes. License: GPL-2.0-or-later.
