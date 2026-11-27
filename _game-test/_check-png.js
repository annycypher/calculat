/* _check-png.js — открыта ли картинка по file:/// как изображение.
   Браузер на голом image-URL строит документ с одним <img>; если картинка декодировалась
   и отрисовалась, naturalWidth/naturalHeight больше нуля.
   Запуск: powershell -File _game-test\cdp-check.ps1 -Url "file:///C:/.../shot.png" -JsFile _game-test\_check-png.js */
(() => {
  const img = document.querySelector('img');
  if (!img) return 'FAIL: в документе нет <img> — браузер не увидел изображение';
  const ok = img.complete && img.naturalWidth > 0 && img.naturalHeight > 0;
  return (ok ? 'OK   ' : 'FAIL ') + 'file:// открыт как изображение'
    + ' — naturalSize=' + img.naturalWidth + 'x' + img.naturalHeight
    + '; complete=' + img.complete
    + '; файл=' + decodeURIComponent(String(location.href).replace('file:///', ''));
})()
