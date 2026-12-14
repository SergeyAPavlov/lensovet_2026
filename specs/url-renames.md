# Переименования URL

Правило проекта: в `build/` только строчная латиница, цифры, `-`, `_` и `.`
(`specs/project-spec.md`, раздел 3.1). 13.12.2026 рубрики переведены с кириллических
слагов на транслит. Заголовки страниц, материалы и значения `tags.md` не менялись —
изменились только адреса виртуальных каталогов коллекции `tags`.

На хостинге старые адреса должны отвечать **301** на новые. Пагинация переименовывается
тем же префиксом: `/tags/<старый>/page/N/` → `/tags/<новый>/page/N/`. Таблица — источник
для правил хостинга; синтаксис зависит от сервера (nginx, Apache, `_redirects` и т. п.).
Это правило для **новых** адресов, которые уже публиковались. Адреса Drupal (`/node/…`,
`/taxonomy/term/…`) не редиректятся: на них стоят страницы-заглушки, см. `specs/legacy-urls.md`.

| Старый URL | Новый URL |
|---|---|
| `/tags/в-2006/` | `/tags/v-2006/` |
| `/tags/вдк/` | `/tags/vdk/` |
| `/tags/встречи-и-юбилеи/` | `/tags/vstrechi-i-jubilei/` |
| `/tags/депутаты/` | `/tags/deputaty/` |
| `/tags/документы/` | `/tags/dokumenty/` |
| `/tags/книги/` | `/tags/knigi/` |
| `/tags/некрологи/` | `/tags/nekrologi/` |
| `/tags/новости/` | `/tags/novosti/` |
| `/tags/новости-сайта/` | `/tags/novosti-sajta/` |
| `/tags/объявления/` | `/tags/objavlenija/` |
| `/tags/проекты/` | `/tags/proekty/` |
| `/tags/протоколы/` | `/tags/protokoly/` |
| `/tags/протоколы-оргкомитета/` | `/tags/protokoly-orgkomiteta/` |
| `/tags/публикации/` | `/tags/publikacii/` |
| `/tags/публикации-1990-1993/` | `/tags/publikacii-1990-1993/` |
| `/tags/решения/` | `/tags/reshenija/` |
| `/tags/слово-депутату/` | `/tags/slovo-deputatu/` |
| `/tags/хроника/` | `/tags/hronika/` |
| `/tags/юбилеи/` | `/tags/jubilei/` |
| `/tags/юбилей-2005/` | `/tags/jubilej-2005/` |
| `/tags/юбилей-2010/` | `/tags/jubilej-2010/` |
| `/tags/юбилей-2015/` | `/tags/jubilej-2015/` |
| `/tags/юбилейное-заседание-2005/` | `/tags/jubilejnoe-zasedanie-2005/` |
| `/tags/юбилейное-заседание-2010/` | `/tags/jubilejnoe-zasedanie-2010/` |

Не менялись: `/tags/1990-1993/`, `/tags/2005/`, `/tags/2006/`, `/tags/2010/`,
`/tags/2011/`, `/tags/2012/`, `/tags/2015/`, `/tags/2017/` и индекс `/tags/`.

Рубрика «Форум» не переносится: страниц `/tags/форум/` и `/tags/forum/` нет.

## Фотогалереи: старый раздел → `/gallery/`

13.12.2026 фотогалерея «Фото 4 апреля 2005 года» вынесена из рубрик в отдельный раздел.
Три альбома получили страницы с превью и полными снимками; старые адреса Drupal получают
заглушки на них. Пункт фотогалерей «Депутаты» (`/taxonomy/term/57/`) отдельной страницы
не имеет — его заглушка ведёт на общий список биографий `/bio/`.

| Старый URL | Новый URL |
|---|---|
| `/tags/фото-4-апреля-2005-года/` | `/gallery/` |
| `/tags/foto-4-aprelja-2005-goda/` | `/gallery/` |
| `/taxonomy/term/8/` | `/gallery/` |
| `/node/24/` | `/gallery/pavel-cyplenkov/` |
| `/node/25/` | `/gallery/sergej-ryabov/` |
| `/node/26/` | `/gallery/sergej-pavlov/` |

## Некрологи: `/news/` → `/obituaries/`

13.12.2026 материалы с тегом «Некрологи» вынесены из ленты новостей в отдельный раздел.
Страница-хаб осталась прежней — `/tags/nekrologi/`; статьи переехали с `/news/<слаг>/` на
`/obituaries/<слаг>/`, старые адреса должны отвечать **301**.

| Старый URL | Новый URL |
|---|---|
| `/news/deputat-lensoveta-zhurnalist-nikolaj-andrushhenko/` | `/obituaries/deputat-lensoveta-zhurnalist-nikolaj-andrushhenko/` |
| `/news/kak-vkus-u-smerti-bezuprechen/` | `/obituaries/kak-vkus-u-smerti-bezuprechen/` |
| `/news/m-24-dekabrja-2006-goda-umer-aleksandr-vasilevich-serjakov/` | `/obituaries/m-24-dekabrja-2006-goda-umer-aleksandr-vasilevich-serjakov/` |
| `/news/m-30-marta-iz-zhizni-ushel-halim-tagirovich-bichurin/` | `/obituaries/m-30-marta-iz-zhizni-ushel-halim-tagirovich-bichurin/` |
| `/news/nekrolog-aksakov/` | `/obituaries/nekrolog-aksakov/` |
| `/news/pohorony-jurija-gladkova/` | `/obituaries/pohorony-jurija-gladkova/` |
| `/news/skonchalsja-aleksandr-kirjanovich-egorov/` | `/obituaries/skonchalsja-aleksandr-kirjanovich-egorov/` |
| `/news/skonchalsja-evgenij-aleksandrovich-safronov/` | `/obituaries/skonchalsja-evgenij-aleksandrovich-safronov/` |
| `/news/skonchalsja-nikolaj-nikolaevich-zhuravskij/` | `/obituaries/skonchalsja-nikolaj-nikolaevich-zhuravskij/` |
| `/news/skonchalsja-vladislav-grigorevich-shherbakov/` | `/obituaries/skonchalsja-vladislav-grigorevich-shherbakov/` |
| `/news/spisok-deputatov-petrosoveta-umershih-v-1990-2010-gg/` | `/obituaries/spisok-deputatov-petrosoveta-umershih-v-1990-2010-gg/` |
| `/news/umer-jurij-dzhanovich-derevjanko/` | `/obituaries/umer-jurij-dzhanovich-derevjanko/` |
| `/news/umer-jurij-gladkov/` | `/obituaries/umer-jurij-gladkov/` |
| `/news/umerla-marina-evgenevna-sale/` | `/obituaries/umerla-marina-evgenevna-sale/` |
| `/news/umerla-nina-ivanovna-palmova/` | `/obituaries/umerla-nina-ivanovna-palmova/` |
| `/news/ushel-iz-zhizni-valentin-majorov/` | `/obituaries/ushel-iz-zhizni-valentin-majorov/` |

## Биографии: `/info/` → `/bio/`

13.12.2026 биографии депутатов выделены из `info` в `bio`. Служебные страницы
`/info/o-proekte/`, `/info/rabota-sajta-vosstanovlena/` и страница о Ленсовете XXI созыва
остались на месте. Восемь адресов переехали:

| Старый URL | Новый URL |
|---|---|
| `/info/adushev-vladimir-ivanovich-okrug-289-nevskij-rajon/` | `/bio/adushev-vladimir-ivanovich-okrug-289-nevskij-rajon/` |
| `/info/ageeva-larisa-ivanovna-okrug-169-krasnogvardejskij-rajon/` | `/bio/ageeva-larisa-ivanovna-okrug-169-krasnogvardejskij-rajon/` |
| `/info/aksakov-valerij-ivanovich-okrug-381-frunzenskij-rajon/` | `/bio/aksakov-valerij-ivanovich-okrug-381-frunzenskij-rajon/` |
| `/info/aleksandrov-aleksej-ivanovich-okrug-388-frunzenskij-rajon/` | `/bio/aleksandrov-aleksej-ivanovich-okrug-388-frunzenskij-rajon/` |
| `/info/avvakumov-mihail-nikolaevich-okrug-114-kirovskij-rajon/` | `/bio/avvakumov-mihail-nikolaevich-okrug-114-kirovskij-rajon/` |
| `/info/egorov-aleksandr-kirjanovich/` | `/bio/egorov-aleksandr-kirjanovich/` |
| `/info/trubnikov-georgij-ivanovich-okrug-150-kolpinskij-rajon/` | `/bio/trubnikov-georgij-ivanovich-okrug-150-kolpinskij-rajon/` |
| `/info/vdovin-jurij-innokentevich-okrug-312-petrogradskij-rajon/` | `/bio/vdovin-jurij-innokentevich-okrug-312-petrogradskij-rajon/` |

Пагинации у этих адресов нет. Остальные 372 биографии добавлены из `materials/` и старых
адресов на сайте не имели.
