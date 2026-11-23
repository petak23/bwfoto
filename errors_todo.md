# Zoznam chýb v adresári `app/` – TODO

Dátum kontroly: 2026-11-23 (vetva `vue-3`)
Dátum opráv: 2026-11-23 – všetky miesta opráv sú v kóde označené komentárom **`OPRAVA 2026-11-23`**
(PHP/JS: `// OPRAVA …`, Latte: `{* OPRAVA … *}`, NEON/.htaccess: `# OPRAVA …`).

Postup kontroly:
- `php -l` všetkých PHP súborov – **bez syntaktických chýb**
- `vendor/bin/latte-lint app` – 3 chyby (z toho 2 falošné – vlastný tag `{webpack}`), varovania len pre vlastné filtre
- `vendor/bin/neon-lint` – bez chýb
- kompilácia DI kontajnera (Nette) – **OK**
- `webpack` build (do dočasného adresára) – **OK**, bez chýb a varovaní
- manuálna kontrola kódu (PHP, Latte, Vue/JS)

Overenie po opravách:
- `php -l` všetkých PHP súborov – bez chýb
- `latte-lint` – bez chýb (ostali len 2 falošné hlásenia `{webpack}`)
- kompilácia DI kontajnera + načítanie všetkých tried z `app/` (kontrola kompatibility signatúr pri dedení) – OK
- `webpack` build – OK
- **Netestované v prehliadači / proti DB** – odporúčam prejsť hlavné scenáre (prihlásenie, registrácia, reset hesla, nákup, admin mazanie).

**Ručné kroky, ktoré sa nedajú urobiť v kóde:**
1. Vygenerovať nové kľúče reCaptcha a odstrániť súbor z gitu: `git rm --cached app/FrontModule/config/recaptcha.neon` (už je v `.gitignore`).
2. Spustiť SQL [sql/oprava_2026-11-23.sql](sql/oprava_2026-11-23.sql) (doplní ACL zdroj `Api:Homepage`).
3. Ak sa nahrávané súbory servírujú inak než cez Apache, zabezpečiť zákaz spúšťania skriptov v `www/files/` aj na tom serveri.

Legenda priority: 🔴 kritické / bezpečnosť · 🟠 chyba, ktorá spôsobí pád/nesprávne správanie · 🟡 menšia chyba / pravdepodobný problém · ⚪ upratovanie, zastaralé

---

## 1. Bezpečnosť

- [x] 🔴 **Prístupové údaje v repozitári** – [app/FrontModule/config/recaptcha.neon](app/FrontModule/config/recaptcha.neon) obsahuje `secretKey` reCaptcha a je verzovaný v gite. (`database.neon` a `config.local.neon` sú v `.gitignore`, ale heslá sú v nich v čistom texte – overiť, že na serveri nie sú dostupné z webu.) Kľúč reCaptcha vymeniť a súbor vyradiť z gitu.
  - **Oprava:** `recaptcha.neon` pridaný do [.gitignore](.gitignore), vytvorená šablóna [recaptcha.neon.temp](app/FrontModule/config/recaptcha.neon.temp) s placeholdermi, do `recaptcha.neon` doplnené upozornenie. **Ručne:** vygenerovať nové kľúče a `git rm --cached` (kľúče ostávajú v histórii gitu). Konfiguračné súbory sú v `app/`, kam web nevidí (www root je `www/`).
- [x] 🔴 **Únik odkazu na reset hesla** – `actionForgottenPassword` vracia v JSON odpovedi `params`, ktoré obsahujú `odkaz` s `new_password_key`.
  - **Oprava:** [Api UserPresenter::actionForgottenPassword](app/ApiModule/Presenters/UserPresenter.php) – z odpovede odstránené `params`; vracia sa len `status` a `message`.
- [x] 🔴 **Únik aktivačného odkazu** – `actionRegistration` vracia `params` s aktivačným odkazom.
  - **Oprava:** [Api UserPresenter::actionRegistration](app/ApiModule/Presenters/UserPresenter.php) – `params` odstránené z odpovede.
- [x] 🔴 **Únik `new_password_key` a ďalších citlivých údajov** – `getUserForApi()` vracia všetky stĺpce okrem hesla; `actionGetUserNpk` vracia kľúč aj pri nesprávnom kľúči; `actionGetUserInfo` to isté pre ľubovoľné `id`.
  - **Oprava:** [User_main::getUserForApi()](app/Model/User_main.php) vždy odstráni stĺpce z `SENSITIVE_COLUMNS` (`password`, `new_password_key`, `new_password_requested`, `new_email`, `new_email_key`, `last_ip`, `ban_reason`). `actionGetUserNpk` overuje kľúč novou metódou `User_main::verifyPasswordKey()` a vracia len `status` (pri úspechu `id`, `name`, `email`).
- [x] 🔴 **Upload bez kontroly typu súboru** – súbor sa uloží do `files/prilohy/` s pôvodnou príponou (napr. `.php`).
  - **Oprava:** whitelist prípon [Dokumenty::ALLOWED_EXTENSIONS](app/Model/Dokumenty.php) + `Dokumenty::isAllowedFile()`, použitý v [Api DokumentyPresenter::_saveDocument()](app/ApiModule/Presenters/DokumentyPresenter.php) aj v [AddMultiPrilohyFormFactory](app/AdminModule/components/Clanky/PrilohyClanok/AddMultiPrilohyFormFactory.php). Navyše pridaný [www/files/.htaccess](www/files/.htaccess), ktorý zakazuje spúšťanie skriptov v adresári s nahranými súbormi.
- [x] 🟠 **Vyhľadávanie ignoruje oprávnenia** – hľadá v článkoch, dokumentoch a produktoch bez filtra `hlavne_menu.id_user_roles <= id_reg`.
  - **Oprava:** [Api SearchPresenter](app/ApiModule/Presenters/SearchPresenter.php) – všetkých 6 dotazov má podmienku `hlavne_menu.id_user_roles <= id_reg`.
- [x] 🟠 **Mass-assignment z JSON** – dáta z `php://input` sa bez filtrovania ukladali priamo do DB (`actionSaveMainMenuField`, `actionUpdateNews`, `actionUpdate` v Dokumenty/Products/Slider, `actionSaveUdaj`).
  - **Oprava:** všade whitelist stĺpcov (`array_intersect_key`):
    - [Api MenuPresenter](app/ApiModule/Presenters/MenuPresenter.php) `actionSaveMainMenuField` – povolené len vybrané stĺpce; zmenu vlastníka (`id_user_main`) môže urobiť len vlastník/admin. Nové metódy `checkArticleEdit()` / `isArticleOwner()` kontrolujú oprávnenie na editáciu článku aj v `actionTextsSave`, `actionH1Save`, `actionSaveBorder`, `actionSaveFotocollageSettings`; `actionH1Save` má whitelist stĺpcov.
    - [Api HomepagePresenter::actionUpdateNews](app/ApiModule/Presenters/HomepagePresenter.php) – ukladá len `text`.
    - `actionUpdate` v [Dokumenty](app/ApiModule/Presenters/DokumentyPresenter.php) (`Dokumenty::EDITABLE_COLUMNS`), [Products](app/ApiModule/Presenters/ProductsPresenter.php) (`Products::EDITABLE_COLUMNS`), [Slider](app/ApiModule/Presenters/SliderPresenter.php) (`nadpis`, `popis`, `zobrazenie`, `id_hlavne_menu`) + kontrola existencie záznamu.
    - [Api UdajePresenter::actionSaveUdaj](app/ApiModule/Presenters/UdajePresenter.php) – meniť sa dá len existujúci údaj s `id_user_roles <= id_reg`.
- [x] 🟠 **CORS** – povolený origin `'https://test.bwfoto.sk/api'` sa nikdy nezhodoval; pri nezhode sa posielal prvý origin.
  - **Oprava:** [Api BasePresenter::startup()](app/ApiModule/Presenters/BasePresenter.php) – originy bez cesty (`https://test.bwfoto.sk`, `https://bwfoto.sk`, `https://www.bwfoto.sk`), CORS hlavičky (+ `Vary: Origin`) sa posielajú len pri zhode.
- [x] 🟠 **Email pri každom neoprávnenom/neúspešnom pokuse**, žiadne obmedzenie pokusov o prihlásenie, nezachytená `SendException`.
  - **Oprava:** neoprávnený prístup, neúspešné prihlásenie, obnova hesla/registrácia na neexistujúci/existujúci email sa len **logujú** (`Tracy\Debugger::log(…, 'api-access')`). [Api SignPresenter::actionIn](app/ApiModule/Presenters/SignPresenter.php) – max. 5 neúspešných pokusov z jednej IP za 15 minút (Nette Cache), potom `429`. Ostatné admin emaily idú cez nové `sendAdminMailSafe()` (Api aj Front BasePresenter), ktoré chybu odoslania zaloguje a request nezhodí.
- [x] 🟡 **HTML injection v admin emailoch** – `sendAdminMail` vkladal text bez escapovania.
  - **Oprava:** [Email::sendAdminMail()](app/components/Email/Email.php) – `nl2br(htmlspecialchars($text))`.
- [x] 🟡 `actionGetFromSettings` vracia aj `wwwDir` – absolútnu cestu na serveri.
  - **Oprava:** [Api UdajePresenter](app/ApiModule/Presenters/UdajePresenter.php) – `wwwDir` odstránené z povolených polí (Vue ho nepoužíva).

## 2. API modul (`app/ApiModule`)

- [x] 🟠 **ACL zdroj `Api:Homepage` neexistuje** + `isAllowed()` pre neexistujúci zdroj vyhodí výnimku.
  - **Oprava:** nová metóda `isAllowedSafe()` (Api, Front aj Admin BasePresenter) – pri neexistujúcom zdroji vráti `false` (→ odpoveď 401 namiesto výnimky). Pridaný SQL skript [sql/oprava_2026-11-23.sql](sql/oprava_2026-11-23.sql), ktorý doplní zdroj `Api:Homepage` a oprávnenia (**treba spustiť ručne**).
- [x] 🟠 `actionResetPassword` – volala neexistujúce `flashRedirect()` a komponent `resetPasswordForm`.
  - **Oprava:** akcia prepísaná: prijíma JSON `{id, new_password_key, password, passwordConfirmation}`, overí kľúč cez `verifyPasswordKey()` (hash_equals, platnosť 1 deň), skontroluje heslo a uloží ho. Vue [ResetPasswordForm.vue](app/assets/front/js/vue/components/User/ResetPasswordForm.vue) posiela aj `id` a kľúč; opravené aj `catch` bloky, ktoré používali neexistujúcu premennú `response`.
- [x] 🟠 `actionRegistration` – neexistujúca `$values`, nedefinované `$out`, žiadna validácia.
  - **Oprava:** `pohl` sa berie z `$_post` (len `M`/`Z`), `$out` je vždy definované, validácia emailu, mena (min. 2) a hesla (min. 5). Akcia `Front:User:activateUser` existuje (overené).
- [x] 🟠 `actionGetActualUserProfile` – fatal pre neprihláseného.
  - **Oprava:** pre neprihláseného vráti `{status: 401}`; `User_profiles::getProfile()` je null-safe.
- [x] 🟠 `actionActivateEmail` (Products) – neexistujúce `flashRedirect()`, prístup k `null`.
  - **Oprava:** [Api ProductsPresenter::actionActivateEmail](app/ApiModule/Presenters/ProductsPresenter.php) – `flashMessage()` + `redirect(':Front:User:')`, kľúč cez `verifyPasswordKey(…, '7 days')`, kontrola, že nákup patrí užívateľovi; záverečné `redirect('Homepage:')` opravené na `:Front:Homepage:` (v API module smerovalo na `Api:Homepage`).
- [x] 🟠 `actionChangeNakupStatus` (status 5) – `$p->id_product` na poli.
  - **Oprava:** `$p['id_product']` + kontrola existencie produktu.
- [x] 🟠 `actionNakup` – `DuplicateEmailException` pre existujúci email, `strlen(null)`.
  - **Oprava:** použitá `User_main::updateUserByShopping()` (existujúceho užívateľa aktualizuje, inak vytvorí); `?? ''` pri `adress2`/`firm`; validácia povinných údajov objednávky.
- [x] 🟠 `actionFileDownload` / `actionFileView` – neexistujúce `$this->texts`, `=== FALSE`.
  - **Oprava:** `$this->texty_presentera`, `=== null`.
- [x] 🟠 `_getFileName` – chýbajúca bodka → nový upload prepísal existujúci súbor.
  - **Oprava:** kontrola existencie s `"." . extension`; ošetrený súbor bez prípony.
- [x] 🟡 `is_file($pr->main_file)` relatívne vs. `unlink($this->wwwDir . …)`.
  - **Oprava:** v `_uploadPriloha()` aj `_uploadThumb()` sa testuje aj maže rovnaká cesta `wwwDir/…`; `_uploadThumb` porovnáva s `null`.
- [x] 🟠 Api `LangPresenter` `actionUpdate` a `actionSaveOrder` – neexistujúce `$this->slider`.
  - **Oprava:** obe akcie odstránené (boli skopírované zo `SliderPresenter`, kde existujú); `actionGetTexts` bezpečne číta JSON.
- [x] 🟠 Api `VerziePresenter::actionSendInfoEmail` – `$this->emailControl`, chýbajúca šablóna, bez typu, `null`.
  - **Oprava:** `$this->myMailer`, šablóna z `AdminModule/templates/Verzie/verzie-html.latte`, `int $id`, kontrola existencie, odkaz na `:Admin:Verzie:default`. Opravený aj názov endpointu vo Vue (viď sekcia 7).
- [x] 🟠 Api `UdajePresenter::actionGetUdaje` – zabudnuté `dumpe()`.
  - **Oprava:** `dumpe()` odstránené, výsledok sa prevedie na pole riadkov.
- [x] 🟠 Api `HomepagePresenter` – `$admin->name`, `$last_version['modified']`, `find()->delete()` na `null`, `uloz(null)`.
  - **Oprava:** null-safe `user_admin`, `last_change`; `Verzie::posledna(true)` vracia `null` pri prázdnej tabuľke; `actionDeleteNews` len cez POST + kontrola existencie; `actionUpdateNews` bezpečne číta JSON a kontroluje existenciu.
- [x] 🟠 `actionGetOneHlavneMenuArticle` – `toArray()` na `null`.
  - **Oprava:** pri nenájdení vráti `{error, message}`.
- [x] 🟡 `actionGetSubmenu` – kľúč `poradie`, natvrdo `id_lang = 1`.
  - **Oprava:** výsledok je zoznam (`$out[] = …`), jazyk podľa `$this->language` (`Lang::getLngId()`), stĺpce plne kvalifikované (`hlavne_menu.poradie`).
- [x] 🟡 `?: 1` → „Undefined array key“ pri `upload_max_filesize` bez jednotky.
  - **Oprava:** `?? 1` v Api a Front BasePresenter aj v `AddMultiPrilohyFormFactory`.
- [x] 🟡 `getActualUserInfo` – `prihlas_teraz->format()` na NULL, chýbajúci `avatar`.
  - **Oprava:** null-safe operátory a `?? null` pre všetky exportované polia.
- [x] 🟡 „Undefined array key“ pri chýbajúcich kľúčoch v JSON – takmer vo všetkých API akciách.
  - **Oprava:** nová metóda `BasePresenter::getJsonInput()` (vždy vráti pole) a `?? …` pri čítaní kľúčov vo všetkých API akciách čítajúcich `php://input`.
- [x] ⚪ `exit;` za `sendJson()`.
  - **Oprava:** odstránené (Products `actionSave`), doplnená kontrola existencie článku.
- [x] ⚪ Vstup do `LIKE` nebol escapovaný.
  - **Oprava:** `addcslashes($searchStr, '%_\\')`.

## 3. Front modul – presentery (`app/FrontModule/Presenters`)

- [x] 🔴 **Reset hesla cudzieho účtu** – formulár menil heslo podľa skrytého poľa `id`.
  - **Oprava:** [ResetPasswordFormFactory](app/FrontModule/forms/User/ResetPasswordFormFactory.php) – skryté pole `id` odstránené; `create($language, $id_user)` dostáva id overené v [UserPresenter::actionResetPassword](app/FrontModule/Presenters/UserPresenter.php) (`$this->reset_user_id`).
- [x] 🔴 **Voľné porovnanie kľúčov (`==`) s `NULL`**, chýbajúca expirácia.
  - **Oprava:** nová metóda [User_main::verifyPasswordKey()](app/Model/User_main.php) – neprázdny kľúč (min. 10 znakov), `hash_equals()`, platnosť podľa `new_password_requested` (reset 1 deň, aktivácia 7 dní). Použitá vo Front `actionActivateUser`, `actionResetPassword`, v API `actionGetUserNpk`, `actionResetPassword`, `actionActivateEmail`. `UserLogPresenter::actionActivateNewEmail` a `actionNewsUnsubscribe` porovnávajú cez `hash_equals()` s kontrolou neprázdnosti. Pri registrácii sa ukladá aj `new_password_requested`.
- [x] 🟠 Registrácia ukladá stĺpec `'meno'`; nedefinované `$uloz_user_main`.
  - **Oprava:** stĺpec `name`, `$uloz_user_main = FALSE` pred podmienkou.
- [x] 🟠 `$this->link('User:forgotPassword')`.
  - **Oprava:** `User:forgottenPassword`.
- [x] 🟠 `actionActivateUser`, `actionResetPassword`, `actionNewsUnsubscribe` – prístup k `null`.
  - **Oprava:** prvé dve cez `verifyPasswordKey()` (vracia `null` → chybová hláška); `actionNewsUnsubscribe(int, string)` kontroluje `null` užívateľa aj profilu.
- [x] 🟡 `findOneBy(['nazov' => 'registracia_enabled'])->text`.
  - **Oprava:** `$this->udaje->getValByName('registracia_enabled')` (2×).
- [x] 🟠 `UserLogPresenter::startup()` – fatal pre neprihláseného pri `activateNewEmail`.
  - **Oprava:** `$this->uzivatel` sa načíta len pre prihláseného; ak sa užívateľ nenájde (zmazaný), odhlásenie a presmerovanie.
- [x] 🟠 `$this->uzivatel->user_profile->…`.
  - **Oprava:** `user_profiles?->…`; predvolená hodnota pre upload pole `avatar` sa už nenastavuje.
- [x] 🟠 `catch (Exception $e)` bez `use Exception;` (UserLogPresenter, Front Kontakt).
  - **Oprava:** doplnené `use Exception;` v [UserLogPresenter](app/FrontModule/Presenters/UserLogPresenter.php) aj [Front Kontakt](app/FrontModule/components/User/Kontakt.php).
- [x] 🟠 `UserLogPresenter::confirmedDelete($id, $nazov)` – zlá signatúra, `$this->context`, zlé id, IDOR.
  - **Oprava:** `confirmedDelete(array $params)`, zmazať sa dá len vlastný účet, cesta cez `$this->nastavenie['wwwDir']`, `delUser()` dostáva id užívateľa, profil sa zmaže po `user_main`.
- [x] 🟠 Front `questionDelete(Html $dialog, …)` – TypeError.
  - **Oprava:** typ `PeterVojtech\Confirm\ConfirmationDialog`.
- [x] 🟠 Filtre `menu_mutacia_*` (Front aj Admin) – `!== FALSE`, stĺpec `nazov`, neinjektovaný `hlavne_menu_lang` v Admin.
  - **Oprava:** `!== null`, `menu_name`; v [Admin BasePresenter](app/AdminModule/presenters/BasePresenter.php) pridané `@inject DbTable\Hlavne_menu_lang`.
- [x] 🟠 `$this->verzie->posledna()->modified` – fatal pri prázdnej tabuľke.
  - **Oprava:** null-safe (prázdny dátum).
- [x] 🟡 ACL kontrola aj pre `ErrorPresenter`; pri páde DB nevie chybová stránka nič zobraziť.
  - **Oprava:** Front BasePresenter preskočí ACL pre `ErrorPresenter` a používa `isAllowedSafe()`. [ErrorPresenter](app/FrontModule/Presenters/ErrorPresenter.php) obalí `startup()` aj `beforeRender()` do `try/catch` – pri zlyhaní sa zobrazí jednoduchá `500.latte` (bez layoutu a DB).
- [x] 🟡 `data-toggle="collapse"` (Bootstrap 4).
  - **Oprava:** `data-bs-toggle`.
- [x] 🟡 Zbytočné `$dialog->getQuestionPrototype()` (Front aj Admin).
  - **Oprava:** odstránené vo Front/Admin BasePresenter, Admin `UdajePresenter`, `ProductsPresenter`.
- [x] 🟠 `$this->redirect(301, …)`.
  - **Oprava:** `redirectPermanent()`.
- [x] 🟡 `createComponentKomentar` – neexistujúca `komentarControlFactory`.
  - **Oprava:** metóda odstránená.
- [x] 🟡 Vsuvka pre komponent `aktualne` – mŕtvy kód.
  - **Oprava:** odstránená.
- [x] ⚪ `ErrorPresenter` – `$exception` bez typu.
  - **Oprava:** `renderDefault(\Throwable $exception)`; nezávislosť na DB riešená cez `try/catch` (viď vyššie) namiesto samostatného presentera.

## 4. Admin modul – presentery (`app/AdminModule/presenters`)

- [x] 🟠 **Súkromné vlastnosti rodiča v potomkoch** – `$dir_to_menu`, `$dir_to_images`.
  - **Oprava:** v [Admin BasePresenter](app/AdminModule/presenters/BasePresenter.php) zmenené na `protected`.
- [x] 🟠 **`ConfirmationDialog` volá handler s jedným poľom** – nekompatibilné signatúry `confirmedDelete`.
  - **Oprava:** všetky handlery zjednotené na `confirmedDelete(array $params)` – Admin [User](app/AdminModule/presenters/UserPresenter.php) (berie `druh` z poľa), [Udaje](app/AdminModule/presenters/UdajePresenter.php), [Article](app/AdminModule/presenters/ArticlePresenter.php) (berie `druh` z poľa → vetvy `avatar`/`priloha` fungujú), [Products](app/AdminModule/presenters/ProductsPresenter.php), Front `UserLog`. **Navyše:** Admin [LangPresenter](app/AdminModule/presenters/LangPresenter.php) mal v šablóne odkaz na mazanie, ale metódu `confirmedDelete()` vôbec nemal – doplnená (nezmaže slovenčinu ani jazyk s prekladmi).
- [x] 🟠 `$this->getApplication()->storeRequest()`.
  - **Oprava:** `$this->storeRequest()`.
- [x] 🟠 `getUser($user->id)->id_user_roles` – fatal pre zmazaného užívateľa.
  - **Oprava:** ak sa prihlásený užívateľ v DB nenájde, odhlási sa a pokračuje ako neprihlásený; ACL cez `isAllowedSafe()`.
- [x] 🟠 Clanky/Menu presenter – chýbajúci `$wwwDir`.
  - **Oprava:** [AdminModule/config/services.neon](app/AdminModule/config/services.neon) odovzdáva `%wwwDir%`; [ClankyPresenter](app/AdminModule/presenters/ClankyPresenter.php) ho prijíma a posiela rodičovi.
- [x] 🟠 `actionEdit` – `findBy() !== FALSE`, prepisovanie `$vychodzie_pre_form` (aj v `actionAdd`).
  - **Oprava:** test cez `fetch() !== null`, hodnoty jazykov sa spájajú (`+=`).
- [x] 🟠 `actionAdd` – pre `uroven == 0` sa hľadala `hlavne_menu` s id časti.
  - **Oprava:** pre `uroven == 0` sa berie `id_user_roles` z `hlavne_menu_cast`, inak z `hlavne_menu` (null-safe).
- [x] 🟠 Mazanie prílohy – stĺpce `subor`, `thumb`.
  - **Oprava:** mazanie cez `Dokumenty::removeFile()` (používa `main_file`, `thumb_file`).
- [x] 🟠 `_delHlMenu` – `$p->avatar` pred kontrolou, cesta `www/www/…`, nekonzistentný `vymazSubor()`.
  - **Oprava:** kontrola `$p !== null` pred použitím, cesta `$this->dir_to_menu . avatar`; `vymazSubor(?string): bool` testuje aj maže `wwwDir/…`.
- [x] 🟡 Porovnania `=== FALSE` / `!== FALSE` v `ArticlePresenter`.
  - **Oprava:** všetky nahradené `=== null` / `!== null` (`findBy()` sa už s FALSE neporovnáva vôbec).
- [x] 🟠 `ClankyPresenter::actionEdit2` – `$pom->id` na `null`.
  - **Oprava:** null-safe (`$pom?->id ?? 0`).
- [x] 🟠 `UserPresenter` – chýbajúce `/` v ceste, `$this['usersGrid']`, `$user_d` null.
  - **Oprava:** `$wwwDir . "/" . $dir_to_user . $id`, glob `"$path/*…"`, `usersGrid` odstránený, kontrola existencie užívateľa a zákaz zmazania seba; `delUser()` dostáva id užívateľa.
- [x] 🔴 **CSRF pri mazaní cez signál** (`handleConfirmedDeleteUser`, `handleConfirmedDeleteCategory`).
  - **Oprava:** atribút `#[Requires(methods: 'POST', sameOrigin: true)]`; v šablónach [User/default.latte](app/AdminModule/templates/User/default.latte) a [UserCategories/default.latte](app/AdminModule/templates/UserCategories/default.latte) sú odkazy nahradené POST formulárom s potvrdením. **Navyše:** v `User/default.latte` opravená relácia `user_profile` → `user_profiles`.
- [x] 🟡 `find(...) === FALSE` (User, Lang, Dokumenty).
  - **Oprava:** `=== null`; v `DokumentyPresenter` doplnené typy `int $id`.
- [x] 🟠 `UdajePresenter::actionEdit` – `toArray()` pred kontrolou.
  - **Oprava:** najprv kontrola `null`, potom `toArray()`.
- [x] 🟡 Filter `uprav_radio`.
  - **Oprava:** ošetrený komentár bez `[...]` a položky bez `=`.
- [x] 🟠 `Udaje::getDruh()` vracia `FALSE`.
  - **Oprava:** pri prázdnom kľúči vráti prázdny `Selection` (`findBy('1 = 0')`).
- [x] 🟡 `actionEditProps` / `actionEditPropsCat` – `setDefaults(null)`.
  - **Oprava:** pri nenájdenom zázname presmerovanie s hláškou, inak predvolené hodnoty.
- [x] ⚪ Preklep v názve súboru `ProdustsPresenter.php`.
  - **Oprava:** premenovaný na [ProductsPresenter.php](app/AdminModule/presenters/ProductsPresenter.php) (`git mv`).
- [x] 🟡 `renderSection` – `find()->id_user_roles` na `null`.
  - **Oprava:** kontrola existencie časti, inak presmerovanie na `Homepage:`.

## 5. Modely (`app/Model`)

- [x] 🔴 `User_main::add()` ukladal `needsRehash()` namiesto hashu.
  - **Oprava:** `$this->passwords->hash($password)`.
- [x] 🟠 `add(string $email …)` – TypeError pre `null`, implicitne nullable parametre.
  - **Oprava:** `?string $email`, `?string $password` (aj v `updateUserByShopping`).
- [x] 🟠 `Nakup::getLast()` – relácia `user_profile`, ignorovaný `$pocet`.
  - **Oprava:** `user_profiles?->…`, `limit($pocet)`.
- [x] 🟠 `changeNakupStatus()` – kľúč `old_nakup_status` vs. `old_id_status`, `null`.
  - **Oprava:** v presenteri čítané `old_nakup_status`; model pri neexistujúcom nákupe vráti `null` (presenter → 404).
- [x] 🟠 `User_profiles::delUser()` – pracoval s id profilu ako s id užívateľa.
  - **Oprava:** parameter je teraz id užívateľa; maže `user_prihlasenie` a `user_in_categories`, verzie prevedie na užívateľa 1. Profil už nemaže (robí to volajúci po zmazaní `user_main`). Volania upravené v Admin `UserPresenter` a Front `UserLogPresenter`.
- [x] 🟡 `User_profiles::emailUsersList()` / `emailUsersListStr()` – nefunkčný kód.
  - **Oprava:** odstránené (správna verzia je v `User_main`).
- [x] 🟠 `Clanok_komponenty::testJedinecnosti()` – `=== FALSE`.
  - **Oprava:** `=== null` → jedinečné komponenty sa znovu ponúkajú.
- [x] 🟠 `Clanok_komponenty::getKomponenty()` – komponent mimo `komponenty.neon`, `array_combine` ValueError.
  - **Oprava:** neznámy komponent sa preskočí, parametre sa zarovnajú na rovnaký počet.
- [x] 🟠 `Hlavne_menu_lang::ulozPolozku()` – nenulované `$ut`.
  - **Oprava:** `$ut = []` na začiatku každého jazyka.
- [x] 🟡 `Hlavne_menu_lang::saveText()` – `update()` na `null`.
  - **Oprava:** null-safe (vráti `false`). Rovnako `h1Save()` kontroluje existenciu záznamu.
- [x] 🟡 `Hlavne_menu::_delAvatar(string …)` – null; `Oznam::_delTitleImage`.
  - **Oprava:** `?string`, rovnaká cesta pre `is_file()` aj `unlink()`; `Oznam` odstránený (viď nižšie).
- [x] 🟡 `$v->modified->add(...)` mutuje DateTime v `ActiveRow`.
  - **Oprava:** kód bol v nepoužívanej `_getMenuFront()`, ktorá bola odstránená (viď sekcia 8).
- [x] 🟡 `saveOrder*()` – `$p->id` na `null`.
  - **Oprava:** kontrola `$p !== null` v `Hlavne_menu::saveOrderSubmenu()` aj `Slider::saveOrder()`.
- [x] 🟡 `Table::repair()`, `zmaz()`, `delSpecNazov()` – bez kontroly `null`.
  - **Oprava:** `repair()` vráti `null`, `zmaz()` vráti `0`, `delSpecNazov()` null-safe.
- [x] 🟡 `Slider::remove()`, `Dokumenty::getDocument()`, `User_profiles::getProfile()`, `Lang::getLngId()`, `Verzie::posledna(true)` – prístup k `null`.
  - **Oprava:** všetky null-safe (`remove()` vráti 0, `getDocument()` vráti `{error}`, `getProfile()` `[]`, `getLngId()` `1`, `posledna(true)` `null`). `Slider::remove()` testuje súbor s `www_dir`.
- [x] 🟡 `User_main::findIdBy()` – `!== FALSE`.
  - **Oprava:** `!== null`.
- [x] 🟡 `User_permission` – skopírované metódy, `if ($ov)`.
  - **Oprava:** `vsetky_urovne_array()` a `urovneReg()` odstránené (sú v `User_roles`); `$ov = null` + `$ov !== null`.
- [x] 🟡 `Udaje::getDruh()` – `return FALSE`.
  - **Oprava:** viď sekcia 4 (prázdny `Selection`).
- [x] 🟡 `Udaje::editKey()` – ignoroval `$id_user_main`.
  - **Oprava:** `getByName($key, $id_user_main)`.
- [x] 🟡 `Products_property::saveProductProps()` – `count(null)`.
  - **Oprava:** chýbajúce polia nahradené `[]`, typy `id_products`/`price`; mazanie cez `$v->delete()`. V presenteri kontrola existencie produktu.
- [x] 🟡 `Products::saveUpload()` – bez kontroly obrázka.
  - **Oprava:** `if (!$file->isImage()) return 0;` (aj v presenteri `_saveProduct()`); návratová hodnota cez `instanceof ActiveRow`.
- [x] 🟡 `Oznam` – zlé stĺpce, nepoužívaný model aj komponenty.
  - **Oprava:** odstránené `app/Model/Oznam.php` a `app/AdminModule/components/Oznam/` (neboli registrované v DI ani použité), upravený komentár v `services.neon`.
- [x] ⚪ `ArticleMainMenuException extends ConstraintViolationException`.
  - **Oprava:** `extends \RuntimeException` (všetky miesta chytajú presne `ArticleMainMenuException`).
- [x] ⚪ `News.php`, `AddTypeUdajeFormFactory.php` – konce riadkov `CR`.
  - **Oprava:** prevedené na `LF` (komentár na 2. riadku súboru).
- [x] ⚪ `User_main` konštruktor nevolal `parent::__construct()`.
  - **Oprava:** volá `parent::__construct($db)`.

## 6. Komponenty a formuláre

- [x] 🔴 **Úprava cudzieho profilu (IDOR)** – `UserEditFormFactory` bral `id` zo skrytého poľa.
  - **Oprava:** [UserEditFormFactory](app/FrontModule/forms/UserLog/UserEditFormFactory.php) – skryté pole `id` odstránené, `id = $this->user->getId()`.
- [x] 🟠 `_saveAvatar()` – `repair($id …)` s id užívateľa.
  - **Oprava:** `repair($this->clen->id_user_profiles, …)`; `int $id`, adresár podľa `dir_to_user`; `pohl` sa ukladá do profilu prihláseného užívateľa.
- [x] 🟡 `NewsKeyControl::Spracuj($news)` volané s 2 parametrami a bool.
  - **Oprava:** `Spracuj(string $news)`, volá sa `Spracuj((string)$news)` len ak je pole `news` vo formulári; `Generate()`/`Delete()` null-safe.
- [x] 🟠 **`parent::__construct()` v potomkoch `Control`** (Error: Cannot call constructor).
  - **Oprava:** volanie odstránené vo všetkých komponentoch (12 uvedených + navyše Front `Faktury/ViewFaktury.php` a `components/Clanky/ZobrazKartyPodclankov/FrontZobrazKartyPodclankov.php`, ktoré mali rovnakú chybu). `Admin Oznam/Aktualne.php` a `NahodnaFotka.php` boli odstránené ako mŕtvy kód.
- [x] 🟠 `addPasswordLessFormFactory` – `$values->name` vs. pole `meno`, `null` email, pevné heslo.
  - **Oprava:** `$values->meno`, `add(?string $email)`, náhodné heslo `Random::generate(32)`, porovnanie s `null`.
- [x] 🟠 `Komponenty::handleAddKomponenta` – `$this->flashRedirect()`; neoverený `spec_nazov`.
  - **Oprava:** `$this->presenter->flashRedirect()`; `spec_nazov` sa overí voči `komponenty.neon` (aj v `komponentaUloz()`).
- [x] 🟠 Admin `Kontakt::handleDelete` – mazal prvý komponent v DB, `invalidateControl()`.
  - **Oprava:** filter na `id_hlavne_menu` aktuálneho článku, null-safe, `redrawControl()`.
- [x] 🟡 `TitleArticle` filter `border_x` – `&` namiesto `&&`.
  - **Oprava:** `&&` a `strlen((string)$text)`.
- [x] 🟡 `TitleArticle` – `null` nadradený, signály bez kontroly oprávnenia a CSRF.
  - **Oprava:** null-safe `hlavne_menu_nadradeny?->…`; signály `handleKomentare`, `handleAktualnyProjekt`, `handlePriamyClanok` majú `#[Requires(sameOrigin: true)]` a kontrolu, že ide o vlastníka/admina (nová metóda `canEdit()`); chýbajúci kľúč `komentare`.
- [x] 🟠 `EditMenuFormFactory` – pole `absolutna` sa nezobrazilo, `saveArticle()` ho prepisoval na `NULL`.
  - **Oprava:** `strtolower($name) == "menu"`; [Hlavne_menu::saveArticle()](app/Model/Hlavne_menu.php) ukladá `absolutna` len ak je vo formulári.
- [x] 🟡 `ZobrazClanok` filtre – `!== FALSE`, natvrdo `http://`.
  - **Oprava:** `!== null`, cesta cez `basePath`; deprecated `trText("viac")` → `translate("base_viac")`.
- [x] 🟡 `OdkazNaClanky` – `$article->hlavne_menu` na `null`.
  - **Oprava:** ak článok neexistuje, komponent nič nevykreslí.
- [x] 🟡 `NahodnaFotka` – zlé stĺpce, neregistrovaný.
  - **Oprava:** komponent odstránený (`app/components/Dokumenty/`).
- [x] 🟡 `EditSliderFormFactory` – zlá hláška, nekonzistentné cesty.
  - **Oprava:** hláška „Nahraný súbor nie je obrázok…“, `is_file()` aj `unlink()` s `$slider_dir`, porovnanie `find() === null`.
- [x] 🟡 `AddMultiPrilohyFormFactory` – bez whitelistu prípon.
  - **Oprava:** preskočí neplatné uploady a súbory mimo `Dokumenty::ALLOWED_EXTENSIONS`; `?? 1`; porovnanie s `null`.
- [x] 🟡 `Email` – `find($from)->email` na `null`, kumulácia príjemcov.
  - **Oprava:** fallback na `admin_email`, `nastav()` vytvorí novú `Message` pri každom volaní, prázdne adresy sa vynechajú.
- [x] 🟡 `LanguageMain::getKeyArray()` – „Undefined array key“.
  - **Oprava:** `?? null`.
- [x] ⚪ `RegisterFormFactory::registerFormSubmitted()` – nepoužívaná.
  - **Oprava:** odstránená.
- Doplnkovo opravené: `=== / !== FALSE` pri `find()` aj v [Admin ZobrazClanok.php](app/AdminModule/components/Clanky/ZobrazClanok.php), [Front Faktury/DokumentFormFactory.php](app/FrontModule/components/Faktury/DokumentFormFactory.php), [Front Faktury/ViewFaktury.php](app/FrontModule/components/Faktury/ViewFaktury.php).

## 7. Vue / JavaScript (`app/assets`)

- [x] 🔴 **Cena nákupu sa berie od klienta.**
  - **Oprava:** [Api ProductsPresenter::actionNakup](app/ApiModule/Presenters/ProductsPresenter.php) prepočíta cenu na serveri: produkty z DB (`Products::getProduct()` vrátane vlastností), ceny dopravy a platby z konštánt `SHIPPING_PRICES` / `PAYMENT_PRICES` (musia zodpovedať možnostiam v `BasketShipping.vue`). Odmietne neexistujúce alebo už rezervované/predané produkty. Do `nakup` sa ukladajú údaje produktov z DB.
- [x] 🟠 Front `MainService.js` – natvrdo `localhost`.
  - **Oprava:** `baseUrl` z `data-base-url`; atribút doplnený do [Front @layout.latte](app/FrontModule/templates/@layout.latte).
- [x] 🟠 Admin `MainService.js` – `verzie/sendinfomail`.
  - **Oprava:** `verzie/sendinfoemail/`.
- [x] 🟠 `postResetPassword` – parametre v tele vs. v URL.
  - **Oprava:** API akcia prijíma JSON telo (viď sekcia 2), Vue posiela `id` a `new_password_key`.
- [x] 🟡 Neexistujúce endpointy `devices`, `device/`, `units`, `/login`, `/events`.
  - **Oprava:** odstránené (aj duplicitné `getMySettings()`).
- [x] 🟡 Mazanie noviniek cez GET.
  - **Oprava:** `apiClient.post(...)`; API akcia akceptuje len POST.
- [x] 🟡 `basket.js` – poradie `saveNav()`/`view_part`, zdieľaný `nav_dafault`.
  - **Oprava:** `view_part` sa nastaví pred `saveNav()`; navigácia používa kópiu predvolených hodnôt (`navDefaultCopy()`).
- [x] 🟠 **Mŕtvy kód z Vue 2.**
  - **Oprava:** odstránené všetky uvedené súbory (`front/js/vue/store/index.js`, admin `MainFrame/AdminMenu.vue`, `MainMenu.vue`, `AdminMenu_Homepage.vue`, `MainDocumentsPart.vue`, `Documents/*`, `Products/ProductsMain.vue`, `Products/ProductsGrid.vue`, `Uploader/*`, `Grid/SelectCell.vue`, front `Article/EditTexts.vue`, `Article/EditTitle.vue`, `MultiUploader.vue`, `Fotogalery/Imagetitle.vue`, `ProductsProperties/PpMainEditForm.vue`, `Basket/components/TextImput.vue`, `ColorBorderChange.vue`, `EditTexts copy.vue`) a následne nepoužívané `Grid/GridFooter.vue`, `MainFrame/AdminMenu_Card.vue`. Opakovaná kontrola: žiadny ďalší neimportovaný `.vue` súbor; webpack build prechádza.
- [x] 🟡 `v-html` s dátami zo servera.
  - **Oprava / overenie:** úryvky vo vyhľadávaní ([SearchPresenter](app/ApiModule/Presenters/SearchPresenter.php)) sú teraz bez HTML značiek a escapované (`strip_tags` + `htmlspecialchars`), takže `Autocomplete.vue` dostane bezpečné HTML len so značkou `<b>`. `BasketFinal` dostáva statické správy z API; `VerzieView` text verzie zadáva len admin; flash správy obsahujú len overené vstupy (validovaný email). Komponenty netreba meniť.
- [x] ⚪ `console.log` v kóde.
  - **Oprava:** odstránených 45 samostatných riadkov `console.log(...)` (aj zakomentovaných), `console.error` ponechané. (Pôvodný počet 85 zahŕňal aj súbory, ktoré boli zmazané ako mŕtvy kód.)
- [x] ⚪ Router – prázdny `beforeEach`.
  - **Oprava:** odstránený aj s nepoužitými importmi.
- [x] ⚪ `package.json` – zbytočné závislosti.
  - **Oprava:** `npm uninstall` pre `moment`, `dayjs`, `vue-template-compiler`, `vuedraggable` a navyše nepoužívané `portal-vue`, `remixicon` (aktualizovaný aj `package-lock.json`). `sortablejs` + `sortablejs-vue3` sa používajú, ostali.

## 8. Šablóny (Latte) a konfigurácia

- [x] 🟠 `Menu/krok2.latte` – syntax Latte 2, nepoužívaná.
  - **Oprava:** súbor odstránený.
- [x] ⚪ `latte-lint` – „Unexpected tag {webpack}“.
  - **Oprava:** nie je potrebná (falošný poplach, tag registruje `contributte/webpack`).
- [x] 🟡 `config.local.neon` – `http://http://…`.
  - **Oprava:** `url: http://localhost:8080/` (adresa `webpack-dev-server` z `npm run serve`).
- [x] 🟡 Route `oznam[/<action>]` → neexistujúci presenter.
  - **Oprava:** route odstránená.
- [x] 🟡 Route `'<presenter>/<action>[/cokolvek]'`.
  - **Oprava:** `[/<cokolvek>]`.
- [x] 🟡 `Hlavne_menu::getMenuFront()` / `getMenuMapa()` – nepoužívané a chybné.
  - **Oprava:** odstránené (aj súkromné `_getMenuFront()`, `_getMenuMapa()` a nepotrebný `use App\ApiModule\Components\Menu`).
- [x] ⚪ `Nette\Configurator` deprecated.
  - **Oprava:** `Nette\Bootstrap\Configurator`.
- [x] ⚪ `@Nette\Database\Context` deprecated.
  - **Oprava:** `@Nette\Database\Explorer`.
- [x] ⚪ Tabulátor namiesto apostrofu v komentároch `services.neon`.
  - **Oprava:** opravené v Admin aj Api `services.neon`.
- [x] ⚪ Zakomentované bloky v `NakupPresenter`, `UserCategoriesPresenter`.
  - **Oprava:** odstránené.

---

## Súhrn

Opravené všetky body 1–8. Hlavné zmeny:

1. **Bezpečnosť (🔴)** – API už nevracia kľúče na reset/aktiváciu ani citlivé stĺpce; reset hesla cez overené id a `hash_equals()` s expiráciou; IDOR v úprave profilu; cena nákupu sa počíta na serveri; whitelist prípon a `.htaccess` pre nahrané súbory; CSRF pri mazaní; reCaptcha kľúč mimo gitu (treba ešte vymeniť kľúč).
2. **Pády v bežnej prevádzke (🟠)** – opravené relácie a stĺpce, `User_main::add()`, signatúry `confirmedDelete`, `protected` vlastnosti, `testJedinecnosti`, nedefinované vlastnosti v API, `dumpe()`, front `baseUrl`, `parent::__construct()` v komponentoch.
3. **Porovnania `=== FALSE` s `find()/findOneBy()`** – nahradené `null` v celom `app/`.
4. **Mŕtvy kód** – odstránené Vue 2 komponenty, `Oznam`, `NahodnaFotka`, `Menu/krok2.latte`, nepoužívané metódy a závislosti.

Nové pomocné metódy: `User_main::verifyPasswordKey()`, `isAllowedSafe()` (Api/Front/Admin BasePresenter), `sendAdminMailSafe()` (Api/Front BasePresenter), `Api BasePresenter::getJsonInput()`, `Dokumenty::isAllowedFile()`.
