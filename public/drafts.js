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
    const groupPages = new Map();
    const keyInput = document.querySelector('#draft-key');
    const localAccess = document.querySelector('#draft-auth').hidden;
    keyInput.value = sessionStorage.getItem('draft-access-key') || '';
    async function api(record) {
        const response = await fetch('?draft_api=1', {
            method: record ? 'POST' : 'GET',
            headers: { 'X-Draft-Key': keyInput.value, 'Content-Type': 'application/json' },
            body: record ? JSON.stringify(record) : undefined,
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Gagal mengakses draf.');
        return result;
    }
    document.querySelector('#connect-drafts').addEventListener('click', () => {
        sessionStorage.setItem('draft-access-key', keyInput.value);
        refresh().catch(report);
    });
    const request = indexedDB.open('calibration-worksheet-drafts', 1);
    request.onupgradeneeded = () => request.result.createObjectStore('drafts', { keyPath: 'id' });
    const database = new Promise((resolve, reject) => {
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
        request.onblocked = () => { status.textContent = 'Tutup tab aplikasi lain lalu muat ulang untuk membuka penyimpanan draf.'; };
    });
    database.catch(() => {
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
});
    document.querySelector('#migrate-drafts').addEventListener('click', async () => {
        try {
            const db = await database;
            const old = await new Promise((resolve, reject) => {
                const query = db.transaction('drafts').objectStore('drafts').getAll();
                query.onsuccess = () => resolve(query.result);
                query.onerror = () => reject(query.error);
            });
            const existing = new Set((await api()).map(record => record.id));
            let copied = 0;
            for (const record of old) {
                if (existing.has(record.id)) continue;
                const entries = [];
                for (const [field, value] of record.entries) {
                    if (value instanceof File && value.size) {
                        const data = await new Promise((resolve, reject) => {
                            const reader = new FileReader();
                            reader.onload = () => resolve(reader.result.split(',')[1]);
                            reader.onerror = reject;
                            reader.readAsDataURL(value);
                        });
                        entries.push([field, { fileData: data, name: value.name, type: value.type }]);
                    } else if (!(value instanceof File)) entries.push([field, value]);
                }
                await api({ ...record, revision: 1, entries });
                copied++;
            }
            await refresh();
            status.textContent = copied + ' draf browser berhasil disalin ke MySQL.';
        } catch (error) { report(error); }
    });

    function report(error) {
        status.textContent = 'Draf belum tersimpan. ' + (error.message || 'Penyimpanan browser tidak tersedia.');
    }

    async function refresh() {
        if (!keyInput.value && !localAccess) return;
        records = await api();
        for (const record of records) {
            record.entries = record.entries.map(([name, value]) => {
                if (value && typeof value === 'object' && value.fileData) {
                    const bytes = Uint8Array.from(atob(value.fileData), char => char.charCodeAt(0));
                    value = new File([bytes], value.name, { type: value.type });
                }
                return [name, value];
            });
        }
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
            const pageCount = Math.ceil(items.length / 10);
            const page = Math.min(groupPages.get(group) || 1, pageCount);
            groupPages.set(group, page);
            const start = (page - 1) * 10;
            const section = document.createElement('section');
            const title = document.createElement('h3');
            title.textContent = group + ' (' + items.length + ' barang)';
            section.append(title);
            const wrapper = document.createElement('div');
            wrapper.className = 'draft-table-wrap';
            const table = document.createElement('table');
            table.className = 'draft-table';
            table.setAttribute('aria-label', 'Draf ' + group);
            const head = table.createTHead().insertRow();
            for (const label of ['Nama Barang', 'Terakhir Diperbarui', 'Aksi']) {
                const cell = document.createElement('th');
                cell.scope = 'col';
                cell.textContent = label;
                head.append(cell);
            }
            const body = table.createTBody();
            for (const record of items.slice(start, start + 10)) {
                const row = body.insertRow();
                row.insertCell().textContent = record.name;
                row.insertCell().textContent = new Date(record.updated).toLocaleString('id-ID');
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = 'Buka / Revisi';
                button.addEventListener('click', () => openDraft(record));
                button.setAttribute('aria-label', 'Buka atau revisi ' + record.name);
                row.insertCell().append(button);
            }
            wrapper.append(table);
            section.append(wrapper);
            const pagination = document.createElement('nav');
            pagination.className = 'draft-pagination';
            pagination.setAttribute('aria-label', 'Halaman draf ' + group);
            const summary = document.createElement('span');
            summary.textContent = (start + 1) + '–' + Math.min(start + 10, items.length) + ' dari ' + items.length + ' barang · Halaman ' + page + ' dari ' + pageCount;
            pagination.append(summary);
            for (const [label, target] of [['Sebelumnya', page - 1], ['Berikutnya', page + 1]]) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = label;
                button.disabled = target < 1 || target > pageCount;
                button.addEventListener('click', () => {
                    groupPages.set(group, target);
                    render();
                });
                pagination.append(button);
            }
            section.append(pagination);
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
        form.hidden = false;
        form.scrollIntoView({ behavior: 'smooth', block: 'start' });
        current.textContent = 'Sedang merevisi ' + record.name + '. Simpan perubahan melalui tombol di bawah formulir.';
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
        button.setAttribute('aria-busy', 'true');
        button.textContent = 'Menyimpan';
        try {
            const id = activeId || crypto.randomUUID();
            const entries = [];
            for (const [field, value] of new FormData(form)) {
                if (value instanceof File) {
                    if (!value.size) continue;
                    const data = await new Promise((resolve, reject) => {
                        const reader = new FileReader();
                        reader.onload = () => resolve(reader.result.split(',')[1]);
                        reader.onerror = reject;
                        reader.readAsDataURL(value);
                    });
                    entries.push([field, { fileData: data, name: value.name, type: value.type }]);
                } else entries.push([field, value]);
            }
            const record = { id, group, name, updated: Date.now(), revision: activeRevision + 1,
                entries };
            await api(record);
            activeId = id;
            activeRevision = record.revision;
            dirty = false;
            groupInput.value = group;
            nameInput.value = name;
            current.textContent = 'Draf aktif: ' + name + ' — ' + group;
            status.textContent = 'Draf barang berhasil disimpan.';
            await refresh();
        } catch (error) { report(error); }
        finally {
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.textContent = 'Simpan Draf';
        }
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
    document.querySelector('#start-item').addEventListener('click', () => {
        document.querySelector('#new-draft').click();
        if (!dirty) {
            form.hidden = false;
            form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            nameInput.focus();
        }
    });
    document.querySelector('#back-to-drafts').addEventListener('click', () => {
        if (dirty && !confirm('Perubahan belum disimpan. Kembali ke daftar draf?')) return;
        dirty = false;
        form.hidden = true;
        document.querySelector('.draft-library').scrollIntoView({ behavior: 'smooth' });
        refresh().catch(report);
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
    search.addEventListener('input', () => {
        groupPages.clear();
        render();
    });
    refresh().catch(report);
})();
