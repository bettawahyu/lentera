import Quill from 'quill';
import 'quill/dist/quill.snow.css';

// The print template editor (admin/templat-cetak/edit): Quill with tables, and a
// side list that inserts {{placeholders}} at the cursor. The HTML goes back in
// the hidden textarea on submit and is cleaned on the server.
const BLOK = /^(kop_surat|pindah_halaman|tabel_)/;

export function pasangEditorTemplat(form) {
    const wadah = form.querySelector('[data-editor-wadah]');
    const isi = form.querySelector('[data-editor-isi]');

    const quill = new Quill(wadah, {
        theme: 'snow',
        modules: {
            table: true,
            toolbar: {
                container: [
                    [{ header: [1, 2, 3, false] }],
                    ['bold', 'italic', 'underline', { script: 'sub' }, { script: 'super' }],
                    [{ align: [] }, { list: 'ordered' }, { list: 'bullet' }, { indent: '-1' }, { indent: '+1' }],
                    [{ size: ['small', false, 'large'] }],
                    ['tabel', 'baris', 'kolom', 'hapus-baris', 'hapus-kolom', 'hapus-tabel'],
                    ['clean'],
                ],
                handlers: {
                    tabel: () => quill.getModule('table').insertTable(2, 2),
                    baris: () => quill.getModule('table').insertRowBelow(),
                    kolom: () => quill.getModule('table').insertColumnRight(),
                    'hapus-baris': () => quill.getModule('table').deleteRow(),
                    'hapus-kolom': () => quill.getModule('table').deleteColumn(),
                    'hapus-tabel': () => quill.getModule('table').deleteTable(),
                },
            },
        },
    });

    // Text labels for the table buttons, which have no Quill icon.
    const label = { tabel: '+Tabel', baris: '+Baris', kolom: '+Kolom', 'hapus-baris': '−Baris', 'hapus-kolom': '−Kolom', 'hapus-tabel': '−Tabel' };
    Object.entries(label).forEach(([nama, teks]) => {
        const tombol = form.querySelector(`.ql-${nama}`);
        if (tombol) {
            tombol.textContent = teks;
            tombol.style.width = 'auto';
            tombol.setAttribute('aria-label', teks);
            tombol.title = teks;
        }
    });

    quill.clipboard.dangerouslyPasteHTML(isi.value, 'silent');
    quill.history.clear();

    form.querySelectorAll('[data-sisip]').forEach((tombol) => {
        tombol.addEventListener('click', () => {
            const nama = tombol.dataset.sisip;
            const pilihan = quill.getSelection(true);
            let posisi = pilihan ? pilihan.index : quill.getLength() - 1;
            let teks = `{{${nama}}}`;
            if (BLOK.test(nama)) {
                // A block (letterhead, table, page break) goes on its own line.
                const [baris, offset] = quill.getLine(posisi);
                if (offset > 0 || (baris && baris.length() > 1)) {
                    teks = `\n${teks}`;
                }
                teks += '\n';
            }
            quill.insertText(posisi, teks, 'user');
            quill.setSelection(posisi + teks.length, 0, 'user');
        });
    });

    form.addEventListener('submit', () => {
        isi.value = quill.root.innerHTML;
    }, true);
}
