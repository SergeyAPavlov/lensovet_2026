# Адреса старого сайта

Старый сайт работал на Drupal 6 и отдавал материалы по адресам `/node/<nid>`, а рубрики —
по `/taxonomy/term/<tid>`. 13.12.2026 для них собраны страницы-заглушки: они отвечают
на старом адресе, показывают надпись «Страница переехала, см. по ссылке» и ведут на
актуальную страницу нового сайта. У заглушек `robots: noindex, follow`; canonical
указывает на новый адрес, а в sitemap.xml они не попадают.

Карта хранится в `site/legacy.json` (153 адреса: 94 узла `/node/*`, 53 термина
`/taxonomy/term/*` и 6 служебных разделов). Готовые заглушки лежат в `site/publish/` вместе
с `CNAME` и `.nojekyll`. Пересобирает их `composer refresh-legacy`
(`php tools/build-legacy.php site/publish`), а копирует в `build/` и `docs/` скрипт
`tools/copy-publish.php` при `composer build` и `composer publish`. Каталоги контента ForkGen
не могут начинаться с цифры, поэтому заглушки собираются из готового `build/404.html`:
берётся каркас сайта и заменяется содержимое.

## Материалы и страницы `/node/*`

| Старый адрес | Заголовок старой страницы | Новый адрес |
|---|---|---|
| `/node/1` | Работа сайта восстановлена | `/info/rabota-sajta-vosstanovlena/` |
| `/node/2` | ПРОТОКОЛЫ № 1,2,3,4 заседания Временного депутатского комитета | `/news/protokoly-1-2-3-4-zasedanija-vremennogo-deputatskogo/` |
| `/node/3` | ПЛАН  РАБОТЫ ВДК на 2005 год | `/news/plan-raboty-vdk-na-2005-god/` |
| `/node/4` | Новости, протокол N9 | `/news/novosti-protokol-n9/` |
| `/node/5` | Положение о ВДК | `/news/polozhenie-o-vdk/` |
| `/node/6` | Проект Положения о Фонде | `/news/proekt-polozhenija-o-fonde/` |
| `/node/7` | Владимир Косарев, "Записки депутата" | `/news/vladimir-kosarev-zapiski-deputata/` |
| `/node/8` | 15-летие петербургской демократической революции | `/news/m-15-letie-peterburgskoj-demokraticheskoj-revoljucii/` |
| `/node/9` | Как начинался петербургский парламентаризм | `/news/kak-nachinalsja-peterburgskij-parlamentarizm/` |
| `/node/10` | Решение Юбилейного заседания | `/news/reshenie-jubilejnogo-zasedanija/` |
| `/node/11` | Празднование юбилея | `/news/prazdnovanie-jubileja/` |
| `/node/12` | Двадцать вторая сессия | `/news/dvadcat-vtoraja-sessija/` |
| `/node/13` | Материалы к Юбилейному заседанию | `/news/materialy-k-jubilejnomu-zasedaniju/` |
| `/node/14` | Обращение Оргкомитета "15 лет парламентаризма в Санкт-Петербурге" | `/news/obrashhenie-orgkomiteta-15-let-parlamentarizma-v-sankt/` |
| `/node/15` | Вышла в свет книга: «Автобиография Петербургского горсовета» | `/news/vyshla-v-svet-kniga-avtobiografija-peterburgskogo-gorsoveta/` |
| `/node/16` | Подписано распоряжение о праздновании юбилея | `/news/podpisano-rasporjazhenie-o-prazdnovanii-jubileja/` |
| `/node/17` | Памятная медаль «В ознаменование 15-летия парламентаризма в СПб» | `/news/pamjatnaja-medal-v-oznamenovanie-15-letija-parlamentarizma/` |
| `/node/18` | Обращение к петебургским бизнесменам | `/news/obrashhenie-k-peteburgskim-biznesmenam/` |
| `/node/19` | Страница Г.И. Трубникова | `/news/stranica-g-i-trubnikova/` |
| `/node/20` | Протоколы: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 12, 13. | `/news/protokoly-1-2-3-4-5-6-7-8-9-10-11-12-12-13/` |
| `/node/21` | О праздновании 15-летней годовщины Ленсовета | `/news/o-prazdnovanii-15-letnej-godovshhiny-lensoveta/` |
| `/node/22` | Регламент оргкомитета | `/news/reglament-orgkomiteta/` |
| `/node/23` | Вниманию выступавших! | `/news/vnimaniju-vystupavshih/` |
| `/node/24` | Фотографии с юбилейного заседания -  Павел Цыпленков | `/gallery/pavel-cyplenkov/` |
| `/node/25` | Фотографии с юбилейного заседания - Сергей Рябов | `/gallery/sergej-ryabov/` |
| `/node/26` | Фотографии с юбилейного заседания - Сергей Павлов | `/gallery/sergej-pavlov/` |
| `/node/27` | Могила М.И.Пирогова на Волковом кладбище | `/news/godovshhina-smerti-mihaila-ivanovicha-pirogova/` |
| `/node/28` | Годовщина смерти Михаила Ивановича Пирогова | `/news/godovshhina-smerti-mihaila-ivanovicha-pirogova/` |
| `/node/29` | Проект Устава Санкт-Петербурга | `/news/proekt-ustava-sankt-peterburga/` |
| `/node/30` | ПРОТОКОЛ № 6 заседания ВДК  (в режиме рабочего совещания) | `/news/protokol-6-zasedanija-vdk-v-rezhime-rabochego-soveshhanija/` |
| `/node/31` | Протокол № 8 заседания ВДК от 01.11.2005 г. | `/news/protokol-8-zasedanija-vdk-ot-01-11-2005-g/` |
| `/node/32` | Решение по организации проведения мониторинга | `/news/reshenie-po-organizacii-provedenija-monitoringa/` |
| `/node/33` | АВВАКУМОВ Михаил Николаевич. Округ № 114  (Кировский район) | `/bio/avvakumov-mihail-nikolaevich-okrug-114-kirovskij-rajon/` |
| `/node/34` | ВДОВИН Юрий Иннокентьевич. Округ  № 312 (Петроградский район) | `/bio/vdovin-jurij-innokentevich-okrug-312-petrogradskij-rajon/` |
| `/node/35` | ТРУБНИКОВ Георгий Иванович . Округ № 150 (Колпинский район) | `/bio/trubnikov-georgij-ivanovich-okrug-150-kolpinskij-rajon/` |
| `/node/36` | Ленсовет XXI созыва - Санкт-Петербургский городской Совет | `/info/lensovet-xxi-sozyva-sankt-peterburgskij-gorodskoj-sovet/` |
| `/node/37` | Хроника последнего Ленсовета | `/news/hronika-poslednego-lensoveta/` |
| `/node/38` | Об органах государственной власти и управления СПб | `/news/ob-organah-gosudarstvennoj-vlasti-i-upravlenija-spb/` |
| `/node/39` | О выборах в Городское собрание Санкт-Петербурга | `/news/o-vyborah-v-gorodskoe-sobranie-sankt-peterburga/` |
| `/node/40` | Очередное Ежегодное собрание - 6 апреля! | `/news/ocherednoe-ezhegodnoe-sobranie-6-aprelja/` |
| `/node/41` | О повестке дня 6 апреля | `/news/ocherednoe-ezhegodnoe-sobranie-6-aprelja/` |
| `/node/42` | АГЕЕВА Лариса Ивановна. Округ № 169 (Красногвардейский район) | `/bio/ageeva-larisa-ivanovna-okrug-169-krasnogvardejskij-rajon/` |
| `/node/43` | АДУШЕВ Владимир Иванович. Округ № 289 (Невский район) | `/bio/adushev-vladimir-ivanovich-okrug-289-nevskij-rajon/` |
| `/node/44` | АКСАКОВ Валерий Иванович. Округ № 381 (Фрунзенский район) | `/bio/aksakov-valerij-ivanovich-okrug-381-frunzenskij-rajon/` |
| `/node/45` | АЛЕКСАНДРОВ Алексей Иванович. Округ № 388 (Фрунзенский район) | `/bio/aleksandrov-aleksej-ivanovich-okrug-388-frunzenskij-rajon/` |
| `/node/46` | О проекте | `/info/o-proekte/` |
| `/node/48` | Анализ  партийных программ и деятельности партий | `/news/analiz-partijnyh-programm-i-dejatelnosti-partij/` |
| `/node/49` | Беляков Владимир Геннадьевич. Округ № 146 (Колпинский район) | `/news/beljakov-vladimir-gennadevich-okrug-146-kolpinskij-rajon/` |
| `/node/50` | О встрече депутатов 6.04.2006 | `/news/o-vstreche-deputatov-6-04-2006/` |
| `/node/51` | Александр Сазанов. Сообщение о встрече 6 апреля 2006 года | `/news/aleksandr-sazanov-soobshhenie-o-vstreche-6-aprelja-2006-goda/` |
| `/node/52` | Александров Виктор Дмитриевич. Округ № 378 (Фрунзенский район) | `/news/aleksandrov-viktor-dmitrievich-okrug-378-frunzenskij-rajon/` |
| `/node/53` | Алексеев Геннадий Александрович. Округ № 187 (Красносельский район) | `/news/alekseev-gennadij-aleksandrovich-okrug-187-krasnoselskij/` |
| `/node/54` | Алексеев Олег Васильевич. Округ № 308 (Петроградский район) | `/news/alekseev-oleg-vasilevich-okrug-308-petrogradskij-rajon/` |
| `/node/55` | Амосов Михаил Иванович. Округ  № 6 (Василеостровский район) | `/news/amosov-mihail-ivanovich-okrug-6-vasileostrovskij-rajon/` |
| `/node/56` | АНДРЕЕВ Валерий Викторович. Округ  № 152 (Красногвардейский район) | `/news/andreev-valerij-viktorovich-okrug-152-krasnogvardejskij/` |
| `/node/57` | 24 декабря 2006 года  умер Александр Васильевич Серяков | `/obituaries/m-24-dekabrja-2006-goda-umer-aleksandr-vasilevich-serjakov/` |
| `/node/58` | Умер  Юрий Гладков | `/obituaries/umer-jurij-gladkov/` |
| `/node/59` | Как вкус у смерти безупречен… | `/obituaries/kak-vkus-u-smerti-bezuprechen/` |
| `/node/60` | Похороны  Юрия Гладкова | `/obituaries/pohorony-jurija-gladkova/` |
| `/node/61` | Книга Ю.И.Вдовина "Элиты секонд-хэнд, или маргинализация демократии" | `/news/kniga-ju-i-vdovina-elity-sekond-hend-ili-marginalizacija/` |
| `/node/92` | ЩЕРБАКОВ Владислав Григорьевич | `/news/shherbakov-vladislav-grigorevich/` |
| `/node/94` | Щербаков | `/obituaries/skonchalsja-vladislav-grigorevich-shherbakov/` |
| `/node/95` | Скончался Владислав Григорьевич Щербаков | `/obituaries/skonchalsja-vladislav-grigorevich-shherbakov/` |
| `/node/96` | Юбилейное заседание депутатов Ленсовета XXI созыва 5 апреля 2010 года | `/news/jubilejnoe-zasedanie-deputatov-lensoveta-xxi-sozyva-5/` |
| `/node/97` | Депутаты Ленсовета соберутся в Мариинском на парламентский юбилей | `/news/deputaty-lensoveta-soberutsja-v-mariinskom-na-parlamentskij/` |
| `/node/98` | Пресс-релиз о юбилейном заседании Ленсовета | `/news/press-reliz-o-jubilejnom-zasedanii-lensoveta/` |
| `/node/99` | Почему Марина Салье молчала о Путине 10 лет? | `/news/pochemu-marina-sale-molchala-o-putine-10-let/` |
| `/node/100` | Новые ресурсы по Ленсовету | `/news/novye-resursy-po-lensovetu/` |
| `/node/101` | Ненаучная фантастика. Борис ВИШНЕВСКИЙ | `/news/nenauchnaja-fantastika-boris-vishnevskij/` |
| `/node/102` | Скончался Николай Николаевич Журавский | `/obituaries/skonchalsja-nikolaj-nikolaevich-zhuravskij/` |
| `/node/103` | Книга Георгия Трубникова - "Мой сад - гражданское общество" | `/news/kniga-georgija-trubnikova-moj-sad-grazhdanskoe-obshhestvo/` |
| `/node/104` | ЖУРАВСКИЙ Николай Николаевич . Округ  № 291 (Октябрьский район) | `/news/zhuravskij-nikolaj-nikolaevich-okrug-291-oktjabrskij-rajon/` |
| `/node/105` | Резолюция юбилейного собрания 5 апреля 2010 года | `/news/rezoljucija-jubilejnogo-sobranija-5-aprelja-2010-goda/` |
| `/node/106` | 5 апреля 2010 года в Мариинском дворце прошло юбилейное заседание | `/news/m-5-aprelja-2010-goda-v-mariinskom-dvorce-proshlo/` |
| `/node/107` | Ленсовету стыдно за некоторых "своих" | `/news/lensovetu-stydno-za-nekotoryh-svoih/` |
| `/node/108` | Список депутатов Петросовета, умерших в 1990-2010 гг. | `/obituaries/spisok-deputatov-petrosoveta-umershih-v-1990-2010-gg/` |
| `/node/109` | Первые и последние (Борис Вишневский) | `/news/pervye-i-poslednie-boris-vishnevskij/` |
| `/node/110` | «ОНИ БЫЛИ ДВАДЦАТЬ ПЕРВЫМИ» - А.Сазанов | `/news/oni-byli-dvadcat-pervymi-a-sazanov/` |
| `/node/111` | Доклад А.Н.Беляева на юбилейном заседании 5.04.2010 | `/news/doklad-a-n-beljaeva-na-jubilejnom-zasedanii-5-04-2010/` |
| `/node/112` | Тезисы выступления Г.С.Васюточкина на юбилейном заседании 5.04.2010 | `/news/tezisy-vystuplenija-g-s-vasjutochkina-na-jubilejnom/` |
| `/node/113` | С.Н.Егоров - доклад на юбилейном заседании | `/news/s-n-egorov-doklad-na-jubilejnom-zasedanii/` |
| `/node/114` | Тезивы выступления В.Г.Белякова на юбилейном заседании 5.04.2010 | `/news/tezivy-vystuplenija-v-g-beljakova-na-jubilejnom-zasedanii-5/` |
| `/node/115` | Тезисы выступления А.Ю.Сунгурова | `/news/tezisy-vystuplenija-a-ju-sungurova/` |
| `/node/117` | Скончался Александр Кирьянович Егоров | `/obituaries/skonchalsja-aleksandr-kirjanovich-egorov/` |
| `/node/118` | Егоров Александр Кирьянович | `/bio/egorov-aleksandr-kirjanovich/` |
| `/node/119` | Егоров А.К. | `/obituaries/skonchalsja-aleksandr-kirjanovich-egorov/` |
| `/node/120` | Умерла Нина Ивановна Пальмова | `/obituaries/umerla-nina-ivanovna-palmova/` |
| `/node/121` | Умерла Марина Евгеньевна Салье | `/obituaries/umerla-marina-evgenevna-sale/` |
| `/node/122` | Скончался Евгений Александрович Сафронов | `/obituaries/skonchalsja-evgenij-aleksandrovich-safronov/` |
| `/node/123` | Умер Юрий Джанович Деревянко. | `/obituaries/umer-jurij-dzhanovich-derevjanko/` |
| `/node/124` | Встреча депутатов Ленсовета  состоится 10 апреля 2015 года | `/news/vstrecha-deputatov-lensoveta-sostoitsja-10-aprelja-2015-goda/` |
| `/node/125` | Депутат Ленсовета, журналист Николай Андрущенко скончался в больнице | `/obituaries/deputat-lensoveta-zhurnalist-nikolaj-andrushhenko/` |
| `/node/126` | Ушел из жизни Валентин Майоров | `/obituaries/ushel-iz-zhizni-valentin-majorov/` |
| `/node/127` | 30 марта из жизни ушел Халим Тагирович Бичурин | `/obituaries/m-30-marta-iz-zhizni-ushel-halim-tagirovich-bichurin/` |

## Рубрики и указатели `/taxonomy/term/*`

| Старый адрес | Заголовок старой страницы | Новый адрес |
|---|---|---|
| `/taxonomy/term/1` | ВДК | `/tags/vdk/` |
| `/taxonomy/term/2` | Юбилей 2005 | `/tags/jubilej-2005/` |
| `/taxonomy/term/3` | Протоколы оргкомитета | `/tags/protokoly-orgkomiteta/` |
| `/taxonomy/term/4` | Юбилейное заседание | `/tags/jubilejnoe-zasedanie-2005/` |
| `/taxonomy/term/5` | Новости | `/tags/novosti/` |
| `/taxonomy/term/6` | Публикации | `/tags/publikacii/` |
| `/taxonomy/term/7` | Слово депутату | `/tags/slovo-deputatu/` |
| `/taxonomy/term/8` | Фото 4 апреля 2005 года | `/gallery/` |
| `/taxonomy/term/9` | 1990-1993 | `/tags/1990-1993/` |
| `/taxonomy/term/10` | Встречи и юбилеи | `/tags/vstrechi-i-jubilei/` |
| `/taxonomy/term/13` | Хроника | `/tags/hronika/` |
| `/taxonomy/term/14` | Решения | `/tags/reshenija/` |
| `/taxonomy/term/15` | Публикации | `/tags/publikacii-1990-1993/` |
| `/taxonomy/term/17` | Протоколы | `/tags/protokoly/` |
| `/taxonomy/term/18` | Аввакумов М.Н. | `/bio/avvakumov-mihail-nikolaevich-okrug-114-kirovskij-rajon/` |
| `/taxonomy/term/19` | Биографии | `/bio/` |
| `/taxonomy/term/20` | Статьи | `/news/` |
| `/taxonomy/term/21` | Документы | `/tags/dokumenty/` |
| `/taxonomy/term/22` | Проекты | `/tags/proekty/` |
| `/taxonomy/term/23` | Вдовин Ю.И. | `/bio/vdovin-jurij-innokentevich-okrug-312-petrogradskij-rajon/` |
| `/taxonomy/term/24` | Трубников Г.И. | `/bio/trubnikov-georgij-ivanovich-okrug-150-kolpinskij-rajon/` |
| `/taxonomy/term/25` | Дискуссия | `/news/` |
| `/taxonomy/term/26` | в 2006 | `/tags/v-2006/` |
| `/taxonomy/term/27` | Объявления | `/tags/objavlenija/` |
| `/taxonomy/term/28` | Индекс | `/bio/` |
| `/taxonomy/term/29` | А | `/bio/letters/a/` |
| `/taxonomy/term/30` | Агеева Л.И. | `/bio/ageeva-larisa-ivanovna-okrug-169-krasnogvardejskij-rajon/` |
| `/taxonomy/term/31` | Адушев В.И. | `/bio/adushev-vladimir-ivanovich-okrug-289-nevskij-rajon/` |
| `/taxonomy/term/32` | Аксаков В.И. | `/bio/aksakov-valerij-ivanovich-okrug-381-frunzenskij-rajon/` |
| `/taxonomy/term/33` | Александров А.И. | `/bio/aleksandrov-aleksej-ivanovich-okrug-388-frunzenskij-rajon/` |
| `/taxonomy/term/34` | О сайте | `/about/` |
| `/taxonomy/term/35` | Б | `/bio/letters/b/` |
| `/taxonomy/term/36` | В | `/bio/letters/v/` |
| `/taxonomy/term/38` | Г | `/bio/letters/g/` |
| `/taxonomy/term/39` | Д | `/bio/letters/d/` |
| `/taxonomy/term/40` | Е | `/bio/letters/e/` |
| `/taxonomy/term/41` | Ж | `/bio/letters/zh/` |
| `/taxonomy/term/43` | Беляков В.Г. | `/bio/beljakov-vladimir-gennadevich-okrug-146-kolpinskij-rajon/` |
| `/taxonomy/term/44` | Александров В.Д. | `/bio/aleksandrov-viktor-dmitrievich-okrug-378-frunzenskij-rajon/` |
| `/taxonomy/term/45` | Алексеев Г.А. | `/bio/alekseev-gennadij-aleksandrovich-okrug-187-krasnoselskij/` |
| `/taxonomy/term/46` | Алексеев О.В. | `/bio/alekseev-oleg-vasilevich-okrug-308-petrogradskij-rajon/` |
| `/taxonomy/term/47` | Амосов М.И. | `/bio/amosov-mihail-ivanovich-okrug-6-vasileostrovskij-rajon/` |
| `/taxonomy/term/48` | Андреев В.В. | `/bio/andreev-valerij-viktorovich-okrug-152-krasnogvardejskij/` |
| `/taxonomy/term/49` | Некрологи | `/tags/nekrologi/` |
| `/taxonomy/term/50` | Щербаков В.Г. | `/bio/shherbakov-vladislav-grigorevich-okrug-244-moskovskij-rajon/` |
| `/taxonomy/term/51` | Щ | `/bio/letters/shh/` |
| `/taxonomy/term/52` | Юбилей 2010 | `/tags/jubilej-2010/` |
| `/taxonomy/term/53` | Книги | `/tags/knigi/` |
| `/taxonomy/term/54` | Журавский Н.Н. | `/bio/zhuravskij-nikolaj-nikolaevich-okrug-291-oktjabrskij-rajon/` |
| `/taxonomy/term/55` | Юбилейное заседание | `/tags/jubilejnoe-zasedanie-2010/` |
| `/taxonomy/term/56` | Егоров А.К, | `/bio/egorov-aleksandr-kirjanovich/` |
| `/taxonomy/term/57` | Депутаты | `/bio/` |
| `/taxonomy/term/58` | Юбилей 2015 | `/tags/jubilej-2015/` |

## Служебные разделы

| Старый адрес | Заголовок старой страницы | Новый адрес |
|---|---|---|
| `/node` | Главная страница старого сайта | `/` |
| `/node/feed` | Лента новостей старого сайта (RSS) | `/news/` |
| `/image` | Фотогалереи старого сайта | `/gallery/` |
| `/image/tid/8` | Фото 4 апреля 2005 года | `/gallery/` |
| `/image/tid/57` | Депутаты — фотогалерея | `/bio/` |
| `/forum` | Форум старого сайта | `/news/` |

## Что не создано

- `/node/47` — материал снят с публикации в Drupal (`status = 0`), старый сайт отвечает 403.
- `/node/116` — новость «Объявление» (`/news/objavlenie/`) удалена из нового сайта 14.12.2026,
  поэтому заглушка на несуществующую целевую страницу не создаётся.
- `/taxonomy/term` — на старом сайте 404, индекса без номера термина не было.
- `/user`, `/user/login`, `/search`, `/tracker`, `/admin/*` — динамические страницы Drupal
  (вход, поиск, отслеживание, админка); статическому сайту они не соответствуют.
- `/taxonomy/term/<tid>/0/feed` и `/node/feed` — RSS-ленты; `/node/feed` получил заглушку
  на `/news/`, отдельные фиды терминов не воспроизводятся.
- `/files/*` и `/images/*` — вложения и снимки Drupal; в старых текстах ссылки уже
  переписаны на новые страницы, а файлы перенесены в каталоги записей (разделы 5.7 и 5.10
  `specs/project-spec.md`).

## Адреса с параметрами

Drupal использовал query-параметры для пагинации (`/node?from=30`,
`/taxonomy/term/49?page=1`). Отдельных файлов для них нет: статический сервер отдаёт
базовую страницу `/node/` или `/taxonomy/term/49/`, сохраняя query-строку. Для старых
адресов без хвостового `/` сервер должен включать `$uri/` (обычная настройка `try_files`
у nginx и DirectoryIndex у Apache).
