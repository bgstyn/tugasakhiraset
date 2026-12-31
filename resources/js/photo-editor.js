const maxBytes = 1024 * 1024;

function encode(canvas, quality) {
    return new Promise((resolve, reject) => {
        canvas.toBlob(blob => blob ? resolve(blob) : reject(new Error('JPEG')), 'image/jpeg', quality);
    });
}

async function compress(cropper, limit, quality) {
    const crop = cropper.getData();
    let edge = Math.min(limit, Math.max(crop.width, crop.height));
    while (edge >= 1) {
        const canvas = cropper.getCroppedCanvas({
            maxWidth: edge, maxHeight: edge, fillColor: '#fff', imageSmoothingQuality: 'high',
        });
        const blob = await encode(canvas, quality);
        if (blob.size <= maxBytes) {
            return { blob, width: canvas.width, height: canvas.height };
        }
        edge = Math.floor(edge * Math.min(0.9, Math.sqrt(maxBytes / blob.size) * 0.95));
    }
    throw new Error('Size');
}

function editPhoto(file, apply) {
    const dialog = document.createElement('dialog');
    dialog.className = 'photo-editor';
    dialog.setAttribute('aria-labelledby', 'photo-title');
    dialog.innerHTML = `
        <h2 id="photo-title">Sesuaikan foto</h2>
        <p>Geser tepi bingkai untuk memotong foto. Hasil disimpan sebagai JPEG maksimal 1 MB.</p>
        <div class="photo-stage"><img alt="Pratinjau foto"></div>
        <div class="photo-controls">
            <label>Rasio potong
                <select data-ratio disabled>
                    <option value="">Bebas</option><option value="1">Persegi (1:1)</option>
                    <option value="1.33333333">Lanskap (4:3)</option><option value="0.75">Potret (3:4)</option>
                </select>
            </label>
            <label>Resolusi maksimum
                <select data-resolution>
                    <option value="800">800 px</option><option value="1280">1280 px</option>
                    <option value="1600" selected>1600 px</option><option value="2048">2048 px</option>
                </select>
            </label>
            <label>Kualitas <output>85%</output>
                <input type="range" min="40" max="95" value="85" step="5">
            </label>
        </div>
        <p role="status">Memuat foto…</p>
        <div class="photo-actions">
            <button type="button" class="ops-button ops-button-secondary" data-reset disabled>Atur ulang</button>
            <button type="button" class="ops-button ops-button-secondary" data-cancel>Batal</button>
            <button type="button" class="ops-button ops-button-primary" data-apply disabled>Gunakan foto</button>
        </div>`;
    const image = dialog.querySelector('img');
    const ratio = dialog.querySelector('[data-ratio]');
    const resolution = dialog.querySelector('[data-resolution]');
    const quality = dialog.querySelector('input');
    const status = dialog.querySelector('[role="status"]');
    const save = dialog.querySelector('[data-apply]');
    const reset = dialog.querySelector('[data-reset]');
    const url = URL.createObjectURL(file);
    let cropper, result, timer;
    let revision = 0;

    // Only the most recent crop can be submitted, even if encoding finishes out of order.
    function refresh() {
        const current = ++revision;
        save.disabled = true;
        status.textContent = 'Menghitung ukuran…';
        dialog.querySelector('output').value = quality.value + '%';
        clearTimeout(timer);
        timer = setTimeout(async () => {
            try {
                const next = await compress(cropper, Number(resolution.value), quality.value / 100);
                if (current !== revision) return;
                result = next;
                status.textContent = `${next.width} × ${next.height} px · ${Math.ceil(next.blob.size / 1024)} KB`;
                save.disabled = false;
            } catch {
                if (current === revision) status.textContent = 'Foto gagal diproses. Coba atur ulang atau pilih foto lain.';
            }
        }, 180);
    }

    dialog.addEventListener('close', () => {
        ++revision;
        clearTimeout(timer);
        cropper?.destroy();
        URL.revokeObjectURL(url);
        dialog.remove();
    });
    dialog.querySelector('[data-cancel]').onclick = () => dialog.close();
    save.onclick = () => {
        const name = file.name.replace(/\.[^.]+$/, '') + '.jpg';
        apply(new File([result.blob], name, { type: 'image/jpeg' }));
        dialog.close();
    };
    reset.onclick = () => {
        quality.value = 85;
        resolution.value = 1600;
        ratio.value = '';
        cropper.setAspectRatio(NaN).reset();
        refresh();
    };
    ratio.onchange = () => cropper.setAspectRatio(parseFloat(ratio.value));
    quality.oninput = resolution.onchange = refresh;
    document.body.append(dialog);
    dialog.showModal();
    image.src = url;
    Promise.all([import('./photo-cropper'), image.decode()]).then(([{ default: Cropper }]) => {
        if (!dialog.open) return;
        cropper = new Cropper(image, {
            viewMode: 1, autoCropArea: 1, background: false, checkOrientation: false,
            ready() { reset.disabled = ratio.disabled = false; refresh(); },
            crop: refresh,
        });
    }).catch(() => { status.textContent = 'Foto tidak dapat dibuka. Batalkan dan pilih gambar JPEG, PNG, atau WebP.'; });
}

document.querySelectorAll('input[data-photo-editor]').forEach(input => {
    const documentField = input.name === 'document';
    const container = input.closest('label') || input;
    const feedback = document.createElement('div');
    feedback.className = 'photo-feedback';
    feedback.innerHTML = '<span role="status"></span><button type="button" hidden>Edit foto</button><button type="button" hidden>Hapus</button>';
    container.after(feedback);
    const [edit, remove] = feedback.querySelectorAll('button');
    const message = feedback.querySelector('span');
    let selected = null;

    function select(file) {
        const transfer = new DataTransfer();
        if (file) transfer.items.add(file);
        input.files = transfer.files;
        selected = file;
        edit.hidden = !file?.type.startsWith('image/');
        remove.hidden = !file;
        message.textContent = file ? Math.ceil(file.size / 1024) + ' KB' : '';
        if (documentField) {
            const preview = document.getElementById('uploadPreview');
            preview.textContent = file?.name || '';
            preview.classList.toggle('hidden', !file);
            document.getElementById('uploadPlaceholder').classList.toggle('hidden', !!file);
        }
    }

    input.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) return select(null);
        // Keep the previous file on cancel. Never submit the unprocessed source.
        select(selected);
        if (documentField && file.type === 'application/pdf') {
            if (file.size <= 5 * maxBytes) select(file);
            else message.textContent = 'PDF maksimal 5 MB.';
        } else if (['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            editPhoto(file, select);
        } else {
            message.textContent = 'Format berkas tidak didukung.';
        }
    });
    edit.onclick = () => editPhoto(selected, select);
    remove.onclick = () => select(null);
    input.form?.addEventListener('reset', () => select(null));
});
