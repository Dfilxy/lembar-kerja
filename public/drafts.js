(() => {
    const backupButton = document.createElement('button');
    backupButton.type = 'button';
    backupButton.textContent = 'Unduh Cadangan Draf';
    document.querySelector('.draft-library').append(backupButton);
    backupButton.addEventListener('click', async () => {
        try {
            const db = await database;
            const rows = await new Promise((resolve, reject) => {
                const query = db.transaction('drafts').objectStore('drafts').getAll();
                query.onsuccess = () => resolve(query.result);
                query.onerror = () => reject(query.error);
            });
            for (const row of rows) {
                row.entries = await Promise.all(row.entries.map(async ([name, value]) => {
                    if (value instanceof File) {
                        if (!value.size) return [name, ''];
                        const fileData = await new Promise((resolve, reject) => {
                            const reader = new FileReader();
                            reader.onload = () => resolve(reader.result.split(',')[1]);
                            reader.onerror = reject;
                            reader.readAsDataURL(value);
                        });
                        return [name, {fileData, name: value.name, type: value.type}];
                    }
                    return [name, value];
                }));
            }
            const link = document.createElement('a');
            link.href = URL.createObjectURL(new Blob([JSON.stringify(rows)], {type:'application/json'}));
            link.download = 'cadangan-draf-kalibrasi.json';
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 1000);
            status.textContent = rows.length + ' draf berhasil diekspor.';
        } catch (error) { report(error); }
    });
    const form = document.querySelector('form');
    const groupInput = document.querySelector('#draft-group');
    const nameInput = document.querySelector('#draft-name');
    const status = document.querySelector('#draft-status');
    const current = document.querySelector('#draft-current');
    const list = document.querySelector('#draft-list');
    const search = document.querySelector('#draft-search');
    let activeId = null;
    let activeRevision = 0;
    let dirty = false;
    let records = [];
    const request = indexedDB.open('calibration-worksheet-drafts', 1);
    request.onupgradeneeded = () => request.result.createObjectStore('drafts', { keyPath: 'id' });
    const database = new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
        request.onblocked = () => { status.textContent = 'Tutup tab aplikasi lain lalu muat ulang untuk membuka penyimpanan draf.'; };
    });

    function report(error) {
        status.textContent = 'Draf belum tersimpan. ' + (error.message || 'Penyimpanan browser tidak tersedia.');
    }

    async function refresh() {
        const db = await database;
        records = await new Promise((resolve, reject) => {
            const query = db.transaction('drafts').objectStore('drafts').getAll();
            query.onsuccess = () => resolve(query.result);
            query.onerror = () => reject(query.error);
        });
        render();
    }

    function render() {
        list.replaceChildren();
        const term = search.value.trim().toLocaleLowerCase('id');
        const groups = new Map();
        for (const record of records.sort((a, b) => b.updated - a.updated)) {
            if (!(record.group + ' ' + record.name).toLocaleLowerCase('id').includes(term)) continue;
            if (!groups.has(record.group)) groups.set(record.group, []);
            groups.get(record.group).push(record);
        }
        if (!groups.size) {
            const empty = document.createElement('p');
            empty.textContent = term ? 'Tidak ada draf yang cocok.' : 'Belum ada draf barang.';
            list.append(empty);
        }
        for (const [group, items] of groups) {
            const section = document.createElement('section');
            const title = document.createElement('h3');
            title.textContent = group + ' (' + items.length + ' barang)';
            section.append(title);
            for (const record of items) {
                const row = document.createElement('div');
                row.className = 'draft-item';
                const text = document.createElement('span');
                text.textContent = record.name + ' · ' + new Date(record.updated).toLocaleString('id-ID');
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = 'Buka / Revisi';
                button.addEventListener('click', () => openDraft(record));
                row.append(text, button);
                section.append(row);
            }
            list.append(section);
        }
    }

    function restoreDefaults() {
        form.reset();
        measurements.innerHTML = initialRows;
        nextRow = measurements.rows.length;
    }

    function openDraft(record) {
        if (dirty && !confirm('Ada perubahan yang belum disimpan. Buka draf lain dan tinggalkan perubahan ini?')) return;
        restoreDefaults();
        const rowIndexes = [...new Set(record.entries.map(([name]) => name.match(/^measurements\[(\d+)\]/)?.[1]).filter(Boolean))];
        const template = measurements.rows[0].cloneNode(true);
        measurements.replaceChildren();
        for (const index of rowIndexes.length ? rowIndexes : ['0']) {
            const row = template.cloneNode(true);
            for (const input of row.querySelectorAll('input')) {
                input.name = input.name.replace(/\[\d+\]/, '[' + index + ']');
                input.setAttribute('aria-label', input.getAttribute('aria-label').replace(/baris \d+/, 'baris ' + (Number(index) + 1)));
                input.value = '';
            }
            measurements.append(row);
        }
        nextRow = Math.max(...rowIndexes.map(Number), 0) + 1;
        for (const [name, value] of record.entries) {
            const input = form.elements.namedItem(name);
            if (!input) continue;
            if (input.type === 'file') {
                const transfer = new DataTransfer();
                if (value instanceof File && value.size) transfer.items.add(value);
                input.files = transfer.files;
            } else if (input.type === 'checkbox') input.checked = true;
            else input.value = value;
        }
        groupInput.value = record.group;
        nameInput.value = record.name;
        unitInput.dispatchEvent(new Event('input'));
        activeId = record.id;
        activeRevision = record.revision;
        dirty = false;
        current.textContent = 'Sedang merevisi ' + record.name + '. Klik Simpan Draf Barang setelah mengubah isian.';
        status.textContent = 'Draf dibuka, termasuk lampiran tanda tangan yang tersimpan.';
    }

    document.querySelector('#save-draft').addEventListener('click', async () => {
        const name = nameInput.value.trim() || form.elements.namedItem('equipment_name').value.trim();
        const group = groupInput.value.trim() || 'Tanpa Kelompok';
        if (!name) {
            status.textContent = 'Isi nama draf barang atau nama alat terlebih dahulu.';
            nameInput.focus();
            return;
        }
        const button = document.querySelector('#save-draft');
        button.disabled = true;
        try {
            const db = await database;
            const id = activeId || crypto.randomUUID();
            const record = { id, group, name, updated: Date.now(), revision: activeRevision + 1,
                entries: [...new FormData(form).entries()] };
            await new Promise((resolve, reject) => {
                const tx = db.transaction('drafts', 'readwrite');
                const store = tx.objectStore('drafts');
                const check = store.get(id);
                let conflict = false;
                check.onsuccess = () => {
                    if (check.result && check.result.revision !== activeRevision) {
                        conflict = true;
                        tx.abort();
                    } else store.put(record);
                };
                tx.oncomplete = resolve;
                tx.onabort = () => reject(new Error(conflict
                    ? 'Draf telah diubah di tab lain. Buka ulang versi terbaru sebelum menyimpan revisi.'
                    : 'Penyimpanan gagal. Periksa kapasitas dan izin penyimpanan browser.'));
                tx.onerror = () => {};
            });
            activeId = id;
            activeRevision = record.revision;
            dirty = false;
            groupInput.value = group;
            nameInput.value = name;
            current.textContent = 'Draf aktif: ' + name + ' — ' + group;
            status.textContent = 'Draf barang berhasil disimpan.';
            await refresh();
        } catch (error) { report(error); }
        finally { button.disabled = false; }
    });

    document.querySelector('#new-draft').addEventListener('click', () => {
        if (dirty && !confirm('Ada perubahan yang belum disimpan. Mulai barang baru?')) return;
        const group = groupInput.value;
        restoreDefaults();
        groupInput.value = group;
        nameInput.value = '';
        activeId = null;
        activeRevision = 0;
        dirty = false;
        fillStandardCertificate();
        unitInput.dispatchEvent(new Event('input'));
        current.textContent = 'Barang baru, belum disimpan.';
        status.textContent = 'Isi barang berikutnya untuk kelompok yang sama.';
        nameInput.focus();
    });
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', () => { dirty = true; });
    form.addEventListener('click', event => {
        if (event.target.closest('#add-row, .remove-row, .reset-panel, #reset-table')) dirty = true;
    });
    window.addEventListener('beforeunload', event => {
        if (dirty) { event.preventDefault(); event.returnValue = ''; }
    });
    window.addEventListener('focus', () => refresh().catch(report));
    search.addEventListener('input', render);
    refresh().catch(report);
})();
