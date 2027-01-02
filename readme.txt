=== Vidim problem! — mapa problema ===
Verzija: 1.10.1
Zahteva: WordPress 6.0+, PHP 7.4+

Interaktivna mapa gradskih problema u Pančevu. Građani prijavljuju probleme
i potvrđuju tuđe prijave („I ja vidim ovaj problem”), administratori proveravaju
prijave pre objave, a statistika pomaže u izboru tema za mesečne kampanje.

== Instalacija ==

1. Dodaci → Dodaj novi → Otpremi dodatak → izaberite mz-mapa-problema.zip → Aktiviraj.
2. Napravite stranicu „Mapa” sa shortcode-om [mz_mapa]
   i stranicu „Prijavi problem” sa shortcode-om [mz_prijava].
   (Mogu biti i na istoj stranici — dugme „Prijavi problem” tada skroluje do forme.)
3. Mapa problema → Podešavanja: upišite adrese ove dve stranice
   i mejl na koji stižu obaveštenja o novim prijavama.
4. Za mapu je najbolji šablon stranice pune širine (u Kadence-u: Page Layout → Fullwidth).
   Kada je stranica uža od ~820 px, lista prijava ide ispod mape.

Opcije mape:  [mz_mapa visina="70vh" lista="ne" forma_link="/prijava/" tip="rupa-na-kolovozu" period="30"]
  tip    – slug jednog ili više tipova, odvojenih zarezom (vidi „Tipovi problema”)
  period – sve | 30 | 90 | godina

== Linkovi za kampanje ==

Mapa upisuje izabrane filtere u adresu stranice, pa se svaki prikaz može podeliti
(dugme „Kopiraj link ovog prikaza”). Primeri:
  …/mapa/?tip=rupa-na-kolovozu&period=30     rupe prijavljene u poslednjih 30 dana
  …/mapa/?q=njegoseva                        sve prijave iz Njegoševe
  …/mapa/?sort=potvrde                       lista po broju potvrda
  …/mapa/#prijava-123                        otvara jednu prijavu

== Tok rada ==

1. Građanin popuni formu → prijava dobija status „Čeka proveru” i ne vidi se javno.
   Na mejl iz podešavanja stiže obaveštenje sa linkom.
2. U meniju „Mapa problema → Čeka proveru” otvorite prijavu, po potrebi ispravite
   tip, opis, adresu ili tačku na mapi, uklonite fotografiju ako se vide lica ili tablice.
3. „Objavi” (ili brza akcija „Odobri i objavi” u listi) → prijava je na mapi.
   Neprikladnu prijavu pomerite u otpad („Odbij”).
4. „Napomena zbora” je javna — npr. kojoj instituciji je problem prosleđen i kada.
5. Ako je građanin ostavio mejl i tražio obaveštenje, automatski dobija mejl
   kada je prijava objavljena.
6. Prijava ostaje na mapi dok je ne uklonite (pomerite u otpad).

Tipove problema, njihove boje i redosled menjate u „Tipovi problema”.

== Lokacija iz fotografije ==

Kada građanin izabere fotografiju koja sadrži GPS koordinate (EXIF), forma ih
pročita u pregledaču. Ako mesto još nije označeno, sama ga označi i popuni adresu.
Ako je već označeno, a fotografija je snimljena dalje od 30 m, samo ponudi
„Koristi lokaciju iz fotografije”. Koordinate van dozvoljene oblasti se ne preuzimaju.
Android (od verzije 10) pri izboru slike iz galerije briše lokaciju iz fotografije,
kao i Viber, WhatsApp i druge aplikacije za poruke. Zato forma na telefonima nudi
i dugme „Slikaj problem sada”: otvara kameru i u istom trenutku uzima lokaciju
telefona, pa se mesto označi samo. Za fotografiju iz galerije bez lokacije forma
čita vreme snimanja: ako je slika mlađa od sat vremena, ističe „Koristi moju
trenutnu lokaciju”, jer je osoba verovatno još na tom mestu.
Server pri čuvanju i dalje briše sve EXIF podatke iz fotografije.

== Duplikati ==

Kada građanin u formi izabere tip i označi mesto, forma proverava da li u krugu
od ~75 m (ili na istoj adresi) već postoji objavljena prijava istog tipa. Ako
postoji, nudi da je potvrdi („I ja vidim ovaj problem”) umesto nove prijave.
Postojeće prijave tog tipa bledo se vide i na maloj mapi u formi.
Na ekranu za proveru prijave okvir „Slične prijave u blizini” pokazuje prijave
istog tipa u krugu od 100 m — i objavljene i one koje čekaju proveru.

== Statistika i izvoz ==

Meni „Statistika”: broj prijava po tipu za poslednjih 6 meseci, tipovi i ulice
sa najviše prijava i potvrda u izabranom periodu, najpotvrđenije prijave,
i izvoz u CSV (otvara se u Excelu / Google Sheets). Lični podaci se ne izvoze.

== Potvrde („I ja vidim ovaj problem”) ==

Svaka objavljena prijava ima dugme za potvrdu. Jedna IP adresa može da potvrdi
istu prijavu jednom u 24 sata, a pregledač pamti potvrdu trajno. To nije
neprobojna zaštita, ali dovoljno otežava veštačko naduvavanje brojeva.

== Fotografije građana na postojećim prijavama ==

U svakoj otvorenoj prijavi na mapi postoji dugme „Dodaj svoju fotografiju”.
Poslata fotografija čeka proveru: stiže mejl, a u meniju „Nove fotografije”
moderator je objavi ili obriše. Objavljene se prikazuju uz prijavu, sa datumom.
Ograničenja: 10 fotografija na sat po IP adresi i 20 dodatih po prijavi.

== Sistem 48 ==

Posle poslate prijave građanin dugmetom „Pošalji Sistemu 48” istu prijavu šalje
i gradu: mejlom na adresu iz podešavanja, sa fotografijom u prilogu. Ime i
kontakt šalju se samo ako ih ostavi u tom okviru; odgovor grada tada stiže
pravo njemu. Svaka prijava može da se pošalje jednom, u roku od 24 sata.
U listi prijava vidi se kada je poslata. Prazna adresa isključuje dugme.

== Moderatori ==

Plugin dodaje ulogu „Moderator prijava”. Korisnik sa tom ulogom vidi samo meni
prijava: proverava, ispravlja, objavljuje i odbija prijave, vidi statistiku i
izvozi CSV. Nema pristup stranicama i člancima sajta, izgledu, dodacima,
tipovima problema ni podešavanjima. Posle prijave ide pravo na „Čeka proveru”.

Dodavanje: Korisnici → Dodaj novog → Uloga: „Moderator prijava”.
Administrator i Urednik imaju sva ovlašćenja nad prijavama; tipove problema
i podešavanja menja samo administrator.

== Privatnost ==

* Ime i kontakt podnosioca vide samo urednici; nikad se ne šalju na javnu mapu.
* IP adrese se ne čuvaju (koristi se samo kratkotrajni heš, za ograničenje broja prijava).
* Fotografije se smanjuju na najviše 1600 px, a pri tome se brišu EXIF podaci
  (lokacija, model telefona). Verzija 1.9.0 čisti i fotografije sačuvane ranije.
* Mapa koristi OpenStreetMap pločice, a pretraga adresa OSM Nominatim
  (samo na klik „Pronađi na mapi”). Leaflet je uključen u plugin, bez CDN-a.

== Zaštita od spama ==

Skriveno polje-zamka, minimalno vreme popunjavanja, ograničenje broja prijava
po IP adresi na sat (podešava se) i, naravno, ručna provera svake prijave.

== REST API ==

GET  /wp-json/mzmp/v1/prijave   odobrene prijave + tipovi (javno)
POST /wp-json/mzmp/v1/prijava   nova prijava
POST /wp-json/mzmp/v1/prijava/{id}/fotografija   fotografija na postojeću prijavu

== Nadogradnja ==

Dodaci → Dodaj novi → Otpremi dodatak → izaberite novi zip → „Zameni trenutnu
verziju otpremljenom”. Podešavanja i prijave ostaju.

== Brisanje ==

Brisanjem plugina uklanjaju se samo podešavanja; prijave ostaju u bazi.
