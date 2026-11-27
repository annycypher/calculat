(async () => {
  const out = [];
  try {
    await WebAssembly.compile(new Uint8Array([0, 97, 115, 109, 1, 0, 0, 0]));
    out.push('WASM: компиляция разрешена (OK)');
  } catch (e) {
    out.push('WASM: ЗАБЛОКИРОВАНА — ' + e.name + ': ' + e.message);
  }
  try {
    out.push('Worker: ' + (typeof Worker !== 'undefined' ? 'есть' : 'нет'));
    const w = new Worker(URL.createObjectURL(new Blob(['self.close()'], { type: 'application/javascript' })));
    out.push('Blob-воркер: создан');
    w.terminate();
  } catch (e) { out.push('Blob-воркер: ошибка ' + e.message); }
  return out.join('\n');
})()
