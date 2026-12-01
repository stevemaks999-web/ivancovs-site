/**
 * Приёмник счетов для Google Drive. Запускается под аккаунтом владельца, поэтому файлы
 * лежат на его Диске и считаются в его квоте.
 *
 * Настройка (один раз, 5 минут):
 * 1. На drive.google.com создайте папку, например «Счета Ivancovs», откройте её и скопируйте
 *    из адреса длинный набор букв после /folders/ (это ID папки).
 * 2. На script.google.com: «Новый проект», вставьте этот код.
 * 3. Слева «Настройки проекта» → «Свойства скрипта» → добавьте два свойства:
 *      FOLDER_ID = ID папки из шага 1
 *      TOKEN     = любой длинный секрет (его же дадим сайту)
 * 4. «Начать развёртывание» → «Новое развёртывание» → тип «Веб-приложение»:
 *      Выполнять от имени: Я;  У кого есть доступ: Все.
 *    Разрешите доступ к Диску и скопируйте адрес веб-приложения.
 * 5. Адрес и TOKEN передайте разработчику: они кладутся на сервер в закрытый файл.
 */
function doPost(e) {
  try {
    var p = JSON.parse(e.postData.contents);
    var props = PropertiesService.getScriptProperties();
    if (!p.token || p.token !== props.getProperty('TOKEN')) return out_({ok: false, error: 'token'});
    if (!/^\d{4}-\d{2}$/.test(p.month) || !/^[\w\-]{3,40}$/.test(p.name)) return out_({ok: false, error: 'bad params'});

    var root = DriveApp.getFolderById(props.getProperty('FOLDER_ID'));
    var it = root.getFoldersByName(p.month);
    var folder = it.hasNext() ? it.next() : root.createFolder(p.month);

    // повторная отправка того же счёта заменяет старый файл
    var old = folder.getFilesByName(p.name + '.pdf');
    while (old.hasNext()) old.next().setTrashed(true);

    var pdf = Utilities.newBlob(p.html, 'text/html', p.name + '.html').getAs('application/pdf').setName(p.name + '.pdf');
    var f = folder.createFile(pdf);
    return out_({ok: true, id: f.getId()});
  } catch (err) {
    return out_({ok: false, error: String(err)});
  }
}

function out_(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}
