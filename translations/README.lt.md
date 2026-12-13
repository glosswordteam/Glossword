<p align="center">
  <a href="../README.markdown">English</a> | <a href="README.es.md">Español</a> | <a href="README.ka.md">ქართული</a> | Lietuvių | <a href="README.ru.md">Русский</a>
</p>

Glossword
=========

Glossword – nemokama, savarankiškai talpinama programa daugiakalbiams
žodynams, terminų žodynėliams ir enciklopedijoms kurti bei publikuoti.
Žiniatinklio administravimo skydelyje galima tvarkyti terminus, temas ir
vertimus bei keisti svetainės išvaizdą naudojant vizualines temas.

- Naujausia laida: [1.8.16](https://github.com/glosswordteam/Glossword/releases/tag/1.8.16)
- Atsisiųsti išeities kodą: [1.8.16 ZIP archyvas](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.16.zip)

Išeities kodo archyve yra visa saugykla. Atskira programa yra kataloge
`1.8/`; įkelkite šio katalogo **turinį** į savo svetainės dokumentų šakninį
katalogą.

Reikalavimai
------------

- PHP 8.5.x su `mbstring`, `mysqli`, `xml` ir `gd` plėtiniais.
- MariaDB 11.8 (naudojama vietinei plėtrai) arba MySQL 8.0.
- PHP vykdymui sukonfigūruotas žiniatinklio serveris ir leidimas diegimo
  programai bei programai rašyti konfigūracijos ir laikinuosius failus.

Diegimas
--------

1. Atsisiųskite ir išskleiskite [naujausios laidos išeities kodo archyvą](https://github.com/glosswordteam/Glossword/archive/refs/tags/1.8.16.zip).
2. Įkelkite katalogo `1.8/` turinį į svetainės dokumentų šakninį katalogą.
   Nepaverskite saugyklos šakninio katalogo vieša svetaine.
3. Sukurkite tuščią MySQL duomenų bazę ir naudotoją, turintį teisę kurti bei
   atnaujinti lenteles.
4. Atidarykite `https://jūsų-domenas.example/gw_install/index.php` ir
   vadovaukitės diegimo vedlio nurodymais. Įveskite duomenų bazės duomenis ir
   paprašyti sukurkite administratoriaus paskyrą.
5. Baigę diegti patikrinkite, ar yra `gw_temp/install_lock.txt`. Šis failas
   neleidžia dar kartą paleisti diegimo vedlio.

Atnaujinimas
------------

Prieš išskleisdami naują laidą, žiniatinklio serveryje įjunkite priežiūros
režimą. Kol vedlys atrakintas, leiskite juo naudotis tik operatoriui.
Glossword nekuria atsarginių kopijų ir jų nereikalauja. Atsarginėmis kopijomis
ir atkūrimu operatorius rūpinasi už programos ribų pasirinktomis priemonėmis.

1.8.16 diegimo vedlys gali tiesiogiai atnaujinti **1.8.12**, **1.8.13**,
**1.8.14** ir **1.8.15**. Jis patikrina duomenų bazės schemą ir atlieka tik
trūkstamus pakeitimus:

1. Įkelkite 1.8.16 failus, išsaugodami `db_config.php` ir savo failus.
2. Ištrinkite `gw_temp/install_lock.txt`.
3. Atidarykite `gw_install/index.php` ir paleiskite
   **Update from 1.8.12 to 1.8.16**. Paraginti prisijunkite administratoriaus
   paskyra ir tęskite, kol vedlys praneš apie pabaigą. Kol atnaujinimas
   nebaigtas, duomenų bazės versija nesikeičia ir programa nepaleidžiama.
   Atnaujinimui nutrūkus, vėl atidarykite vedlį ir tęskite nuo išsaugoto
   žingsnio.
4. Baigę atnaujinti patikrinkite, ar vėl sukurtas
   `gw_temp/install_lock.txt`.

Atnaujinant iš **1.8.12**, vedlys vizualines temas importuoja iš naujo, todėl
jų pakeitimai perrašomi. Atnaujinant iš **1.8.13**, **1.8.14** arba **1.8.15**,
viešosios temos išsaugomos, o atnaujinami tik pakeisti `gw_admin` šablonai ir
ištekliai.

Senesnes versijas pirmiausia reikia atnaujinti iki 1.8.12. 1.8.9, 1.8.10 ir
1.8.11 atnaujinimo scenarijus rasite
[Git istorijoje](https://github.com/glosswordteam/Glossword/tree/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views):

- [Iš 1.8.9 į 1.8.10](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.9-1.8.10.php)
- [Iš 1.8.10 į 1.8.11](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.10-1.8.11.php)
- [Iš 1.8.11 į 1.8.12](https://github.com/glosswordteam/Glossword/blob/abafc291a9ba4aad0c78831af584db7c16fd97b3/1.8/gw_install/views/update_1.8.11-1.8.12.php)

Nukopijuokite reikiamus scenarijus nurodyta tvarka į `gw_install/views/`.
Prieš kiekvieną atnaujinimą pašalinkite `gw_temp/install_lock.txt`, atidarykite
`gw_install/index.php` ir paleiskite kitą atnaujinimą. Pasiekę 1.8.12,
pašalinkite nukopijuotus scenarijus ir paleiskite atnaujinimą iš 1.8.12 į
1.8.16.

Pagalba ir pritaikymas
---------------------

Jei reikia pagalbos diegiant ar pritaikant programą arba norite pranešti apie
problemą, sukurkite [issue](https://github.com/glosswordteam/Glossword/issues).
Nurodykite Glossword, PHP ir MySQL versijas, problemos atkūrimo veiksmus ir
reikšmingus klaidos pranešimus. Neskelbkite slaptažodžių, duomenų bazės
prisijungimo duomenų ar kitos privačios informacijos.

Šios versijos pakeitimus rasite [1.8.16 laidos pastabose](https://github.com/glosswordteam/Glossword/releases/tag/1.8.16).

Vietinė plėtra naudojant Docker
-------------------------------

Saugykloje yra dvi vietinei plėtrai skirtos Docker Compose konfigūracijos:
`docker-compose.yml` ir `docker-compose.macos.yml`. Abi paleidžia programą iš
`1.8/` katalogo su PHP 8.5 ir Apache, o duomenų bazės paslaugai `db`
naudoja `mariadb:11.8`. Duomenų bazei valdyti galima naudoti phpMyAdmin.

> **Tik plėtrai.** Konfigūracijoje naudojami nekintami slaptažodžiai,
> phpMyAdmin pasiekiamas neprisijungus, o įrašomuose kataloguose leidžiama
> rašyti visiems. Neatverkite jos internete ir nenaudokite produkcinėje
> aplinkoje.

### Reikalavimai

- Docker Engine su Compose papildiniu (`docker compose`) arba Docker Desktop.
- Pagrindiniame kompiuteryje turi būti laisvi prievadai `8082` ir `8182`.
- Numatytoji konfigūracija veikia x86-64 ir „Apple silicon“ platformose.
  Atskira macOS konfigūracija tebėra prieinama esamoms įdiegtims.

### Paslaugos

| Paslauga | Konteineris | Adresas | Paskirtis |
|---|---|---|---|
| `php` | `glossword-php` | <http://localhost:8082> | Glossword (PHP 8.5 + Apache) |
| `db` | `glossword-db` | nepaskelbtas | MariaDB 11.8; duomenys tome `glossword_mariadb_data` |
| `db` (macOS) | `glossword-macos-db` | nepaskelbtas | MariaDB 11.8; duomenys tome `glossword_macos_mysql_data` |
| `phpmyadmin` | `glossword-phpmyadmin` | <http://localhost:8182> | phpMyAdmin, prisijungta kaip `glossword` |

Konfigūracijoje sukuriami duomenų bazės prisijungimo duomenys:

| Nustatymas | Reikšmė |
|---|---|
| Pagrindinis kompiuteris | `db` |
| Duomenų bazė | `glossword18` |
| Naudotojas | `glossword` |
| Slaptažodis | `glossword` |
| `root` slaptažodis | `root` |

`1.8/` katalogas prijungiamas prie konteinerio kaip `/var/www/html`, todėl
PHP failų ir šablonų pakeitimai įsigalioja neatkūrus atvaizdo.

### Pirmasis paleidimas

1. Sukurkite atvaizdą ir iš saugyklos šakninio katalogo paleiskite **vieną**
   konfigūraciją:

   Standartinė konfigūracija:

   ```sh
   docker compose up -d --build
   ```

   „Apple silicon“ (M serijos „Mac“):

   ```sh
   docker compose -f docker-compose.macos.yml up -d --build
   ```

   `php` ir `phpmyadmin` paslaugos laukia, kol duomenų bazė bus parengta;
   pirmą kartą tai gali užtrukti iki minutės.

2. Atidarykite <http://localhost:8082>. Jei programa dar neįdiegta, ji
   nukreips į diegimo vedlį (`/gw_install/index.php`).

3. Atlikite diegimo vedlio veiksmus:

   - Pasirinkite **New installation** ir sutikite su licencija.
   - **Duomenų bazės konfigūracija:**
     - **Database host:** `db`. Vedlys siūlo `localhost`, kuris Docker
       aplinkoje neveikia.
     - **Database username / password:** `glossword` / `glossword`.
     - **Table prefix:** `gw_`.
     - **Install sample data:** pasirinktinai; pridedami pavyzdiniai terminai.
     - **Database name:** palikite **Use an existent database** ir
       `glossword18`. Naudotojas `glossword` neturi teisės kurti duomenų bazių.
   - Vedlys prisijungia prie duomenų bazės ir patikrina PHP reikalavimus bei
     rašymo teises.
   - **Administratoriaus paskyra:** nustatykite prisijungimo vardą,
     slaptažodį ir el. pašto adresą. Palikite serverio adresą
     (`localhost:8082`), o kelią – tuščią.

4. Vedlys sukuria `1.8/db_config.php` ir `1.8/gw_temp/install_lock.txt`;
   pastarasis išjungia vedlį. Abu failai priklauso vietinei instaliacijai ir
   Git jų neįtraukia. Svetainę atidarykite adresu
   <http://localhost:8082>, administravimo skydelį –
   <http://localhost:8082/gw_login.php>.

Jei naudojate `docker-compose.macos.yml`, toliau pateiktose komandose po
`docker compose` taip pat pridėkite `-f docker-compose.macos.yml`.

### Kasdienės komandos

Komandas vykdykite iš saugyklos šakninio katalogo.

```sh
docker compose up -d                 # paleisti konteinerius
docker compose stop                  # sustabdyti konteinerius, išsaugoti duomenis
docker compose logs -f php           # Apache prieigos ir klaidų žurnalas
docker compose exec php bash         # atverti apvalkalą PHP konteineryje
docker compose exec db mariadb -uglossword -pglossword glossword18   # MariaDB klientas
docker compose up -d --build php     # atkurti pakeitus Dockerfile arba docker/php.ini
```

Duomenų bazės atsarginės kopijos kūrimas ir atkūrimas:

```sh
docker compose exec -T db mariadb-dump -uglossword -pglossword --no-tablespaces glossword18 > backup.sql
docker compose exec -T db mariadb -uglossword -pglossword glossword18 < backup.sql
```

### Pradėti iš naujo

Norėdami pašalinti konteinerius ir duomenų bazės tomą bei įdiegti iš naujo:

```sh
docker compose down -v
rm 1.8/gw_temp/install_lock.txt
docker compose up -d
```

Tada dar kartą paleiskite diegimo vedlį, kaip aprašyta skyriuje [Pirmasis paleidimas](#pirmasis-paleidimas).

### Konfigūracijos failai

| Failas | Paskirtis |
|---|---|
| `docker-compose.yml` | Paslaugos, prievadai, prisijungimo duomenys ir MariaDB tomas |
| `docker-compose.macos.yml` | „Apple silicon“ konfigūracija su MariaDB 11.8 |
| `Dockerfile` | PHP atvaizdas: `php:8.5.13-apache` su `mysqli`, `gd`, `mbstring`, `xmlreader` |
| `entrypoint.sh` | Suteikia rašymo teises `gw_temp/`, `gw_install/temp/` ir `db_config.php`, tada paleidžia Apache |
| `docker/php.ini` | PHP nustatymai, kopijuojami į atvaizdą (pakeitus reikia atkurti) |
| `docker/000-default.conf` | Apache virtualusis kompiuteris; blokuoja HTTP prieigą prie žurnalų, SQL talpyklos ir atsarginių kopijų |
| `docker/config.user.inc.php` | phpMyAdmin nustatymai |
| `1.8/db_config.php` | Glossword duomenų bazės ir URL nustatymai, kuriuos įrašo vedlys |

MariaDB ir MySQL skiriasi SQL elgsena ir numatytaisiais `sql_mode` nustatymais.
Jei svarbus suderinamumas su MySQL, pakeitimus tikrinkite ir su MariaDB 11.8,
ir su MySQL 8.

Norėdami naudoti kitus pagrindinio kompiuterio prievadus, pakeiskite
naudojamo Compose failo (`docker-compose.yml` arba
`docker-compose.macos.yml`) `ports` įrašus. Jei po diegimo pakeičiate `php`
paslaugos prievadą, atnaujinkite ir `$sys['server_host']` faile
`1.8/db_config.php`, nes pagal jį programa sudaro absoliučiuosius URL.
