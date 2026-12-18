/**
 * ID Card Print Tool – app.js
 * Handles upload, processing, canvas preview (left-right / top-bottom / duplex),
 * export, print, server-side file cleanup, and restart.
 */
'use strict';

/* ═══ STATE ═══════════════════════════════════════════════════ */
const state = {
    queuedFiles:   [],
    uploadedFiles: [],
    cnic:          null,   // { front_file, back_file, front_preview, back_preview, front_dims }
    layout:        'left-right',   // 'left-right' | 'top-bottom' | 'duplex'
    copies:        1,
    widthPct:      85,
    spacingMm:     6,    // vertical spacing BETWEEN copy rows
    innerMm:       4,    // horizontal/vertical gap BETWEEN front and back within one row
    quality:       'medium',
};

/* ═══ DOM REFS ════════════════════════════════════════════════ */
const $  = id => document.getElementById(id);
const dom = {
    dropZone:      $('dropZone'),
    fileInput:     $('fileInput'),
    browseBtn:     $('browseBtn'),
    fileQueue:     $('fileQueue'),
    uploadProgress:$('uploadProgress'),
    progressFill:  $('progressFill'),
    progressText:  $('progressText'),
    uploadBtn:     $('uploadBtn'),
    clearBtn:      $('clearBtn'),
    serverBanner:  $('serverBanner'),
    serverMsg:     $('serverMsg'),

    stepConfig:    $('step-config'),
    thumbFront:    $('thumbFront'),
    thumbBack:     $('thumbBack'),
    labelFront:    $('labelFront'),
    labelBack:     $('labelBack'),

    layoutLR:      $('layoutLR'),
    layoutTB:      $('layoutTB'),
    layoutDuplex:  $('layoutDuplex'),
    layoutHint:    $('layoutHint'),
    layoutBadge:   $('layoutBadge'),

    copiesInput:   $('copiesInput'),
    copiesMinus:   $('copiesMinus'),
    copiesPlus:    $('copiesPlus'),
    copiesHint:    $('copiesHint'),

    widthSlider:   $('widthSlider'),
    widthVal:      $('widthVal'),
    spacingSlider: $('spacingSlider'),
    spacingVal:    $('spacingVal'),
    innerSlider:   $('innerSlider'),
    innerVal:      $('innerVal'),
    qualitySelect: $('qualitySelect'),

    stepPreview:   $('step-preview'),
    page1Label:    $('page1Label'),
    previewHolder: $('previewHolder'),
    canvas1:       $('previewCanvas'),
    canvas2:       $('previewCanvas2'),
    page2Wrap:     $('page2Wrap'),
    spinner:       $('spinner'),
    spinnerMsg:    $('spinnerMsg'),
    exportBar:     $('exportBar'),
    btnPDF:        $('btnPDF'),
    btnPNG:        $('btnPNG'),
    btnJPG:        $('btnJPG'),
    btnPrint:      $('btnPrint'),
    duplexTip:     $('duplexTip'),
    doneMsg:       $('doneMsg'),
    btnRestart:    $('btnRestart'),
    toast:         $('toast'),
};

/* ═══ INIT ════════════════════════════════════════════════════ */
document.addEventListener('DOMContentLoaded', () => {
    bindUpload();
    bindConfig();
    bindExport();
    checkServer();
    // NOTE: files are no longer deleted on tab close / export / print.
    // The server removes them once a day (see CLEANUP_TIME in includes/config.php).
    // Manual deletion is still available via "Clear & Delete Files" and "Start Over".
});

/* ═══ SERVER CHECK ════════════════════════════════════════════ */
async function checkServer() {
    try {
        const r = await fetch(APP_CONFIG.clearEndpoint.replace('clear','check'));
        const d = await r.json();
        if (!d.uploads_writable || !d.processed_writable) {
            showBanner('Directory permissions error. Run: chmod 750 uploads/ processed/');
        } else if (d.img_backend === 'none') {
            showBanner('No PHP image library found. Enable "imagick" or "gd" in cPanel → PHP Extensions.');
        }
    } catch(e) {}
}
function showBanner(msg) {
    if (dom.serverBanner) { dom.serverBanner.style.display = 'block'; dom.serverMsg.textContent = msg; }
}

/* ═══ SERVER CLEAR (manual only: Clear button / Start Over) ══ */
function clearServerFiles() {
    // Use sendBeacon so it fires even on page close
    if (navigator.sendBeacon) {
        navigator.sendBeacon(APP_CONFIG.clearEndpoint, '{}');
    } else {
        fetch(APP_CONFIG.clearEndpoint, { method:'POST', keepalive:true }).catch(()=>{});
    }
}

/* ═══ UPLOAD ══════════════════════════════════════════════════ */
function bindUpload() {
    dom.browseBtn.addEventListener('click', () => dom.fileInput.click());
    dom.fileInput.addEventListener('change', () => {
        if (dom.fileInput.files.length) { addToQueue(Array.from(dom.fileInput.files)); dom.fileInput.value = ''; }
    });
    dom.dropZone.addEventListener('keydown', e => {
        if (e.key==='Enter'||e.key===' ') { e.preventDefault(); dom.fileInput.click(); }
    });
    dom.dropZone.addEventListener('dragover',  e => { e.preventDefault(); dom.dropZone.classList.add('drag-over'); });
    dom.dropZone.addEventListener('dragleave', () => dom.dropZone.classList.remove('drag-over'));
    dom.dropZone.addEventListener('drop', e => {
        e.preventDefault(); dom.dropZone.classList.remove('drag-over');
        const f = Array.from(e.dataTransfer.files);
        if (f.length) addToQueue(f);
    });
    dom.uploadBtn.addEventListener('click', doUpload);
    dom.clearBtn.addEventListener('click', doClear);
}

function addToQueue(files) {
    files.forEach(f => {
        const ext = f.name.split('.').pop().toLowerCase();
        if (!['pdf','jpg','jpeg','png'].includes(ext)) { showToast('"'+f.name+'" – unsupported format', 'error'); return; }
        if (f.size > APP_CONFIG.maxFileSizeMB * 1048576) { showToast('"'+f.name+'" exceeds size limit', 'error'); return; }
        if (state.queuedFiles.length >= APP_CONFIG.maxFiles) { showToast('Max '+APP_CONFIG.maxFiles+' files', 'warning'); return; }
        state.queuedFiles.push(f);
    });
    renderQueue();
}

function renderQueue() {
    dom.fileQueue.innerHTML = '';
    state.queuedFiles.forEach((f, i) => {
        const ext = f.name.split('.').pop().toLowerCase();
        const icon = ext==='pdf'?'📄':'🖼️';
        const div = document.createElement('div');
        div.className = 'file-item';
        div.innerHTML = `<span>${icon}</span><span class="file-item-name">${escHtml(truncate(f.name,40))}</span><span class="file-item-meta">${fmtBytes(f.size)}</span><button class="file-item-remove" data-i="${i}" aria-label="Remove">×</button>`;
        div.querySelector('.file-item-remove').onclick = () => { state.queuedFiles.splice(i,1); renderQueue(); };
        dom.fileQueue.appendChild(div);
    });
    dom.uploadBtn.disabled = state.queuedFiles.length === 0;
    dom.clearBtn.hidden    = state.queuedFiles.length === 0;
}

async function doClear() {
    state.queuedFiles = [];
    renderQueue();
    clearServerFiles();
    state.uploadedFiles = [];
    state.cnic = null;
    showToast('Files cleared from server', 'success');
}

async function doUpload() {
    if (!state.queuedFiles.length) return;
    dom.uploadBtn.disabled = true;
    dom.uploadProgress.hidden = false;
    setProgress(10, 'Uploading…');

    try {
        // PDFs are rendered to images in the browser (no Imagick/GhostScript needed on the server)
        const toSend = [];
        for (const f of state.queuedFiles) {
            if (f.name.toLowerCase().endsWith('.pdf')) {
                setProgress(5, 'Reading PDF…');
                toSend.push(...await pdfToImageFiles(f));
            } else {
                toSend.push(f);
            }
        }
        setProgress(10, 'Uploading…');

        const fd = new FormData();
        toSend.forEach(f => fd.append('files[]', f));

        const resp = await fetch(APP_CONFIG.uploadEndpoint, { method:'POST', body:fd });
        const data = await resp.json().catch(() => ({ success:false, error:'Server error '+resp.status }));
        setProgress(100, 'Done');

        if (!data.success || !data.uploaded?.length) {
            throw new Error(data.error || data.errors?.[0]?.error || 'Upload failed');
        }

        state.uploadedFiles = data.uploaded;
        showToast('✓ Uploaded '+data.uploaded.length+' file(s)', 'success');

        setTimeout(() => { dom.uploadProgress.hidden = true; buildAndProcess(); }, 400);
    } catch(err) {
        dom.uploadProgress.hidden = true;
        dom.uploadBtn.disabled = false;
        showToast('Upload failed: '+err.message, 'error');
    }
}

/**
 * Render the first two pages of a PDF (front, back) to JPEG files in the browser
 * using the bundled pdf.js. Returns File objects named <name>_front.jpg / _back.jpg.
 */
async function pdfToImageFiles(file) {
    if (typeof pdfjsLib === 'undefined') {
        throw new Error('PDF reader failed to load. Refresh the page and try again.');
    }
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'assets/vendor/pdfjs/pdf.worker.min.js';

    const TARGET_DPI = 300, MAX_SIDE_PX = 4200, MAX_PAGES = 2;
    const base = file.name.replace(/\.pdf$/i, '').replace(/[^\w.-]+/g, '_') || 'document';
    const pdf  = await pdfjsLib.getDocument({ data: await file.arrayBuffer() }).promise;
    const out  = [];

    try {
        const n = Math.min(pdf.numPages, MAX_PAGES);
        for (let i = 1; i <= n; i++) {
            const page = await pdf.getPage(i);
            const base1 = page.getViewport({ scale: 1 });
            const scale = Math.min(TARGET_DPI / 72, MAX_SIDE_PX / Math.max(base1.width, base1.height));
            const vp = page.getViewport({ scale });

            const canvas = document.createElement('canvas');
            canvas.width  = Math.round(vp.width);
            canvas.height = Math.round(vp.height);
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#fff';                       // PDFs are transparent by default
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            await page.render({ canvasContext: ctx, viewport: vp }).promise;

            const blob = await new Promise(res => canvas.toBlob(res, 'image/jpeg', 0.95));
            canvas.width = canvas.height = 0;             // free memory
            if (!blob) throw new Error('Could not render page '+i+' of "'+file.name+'"');
            out.push(new File([blob], base + (i === 1 ? '_front.jpg' : '_back.jpg'), { type: 'image/jpeg' }));
        }
    } finally {
        pdf.destroy();
    }
    return out;
}

function setProgress(pct, txt) {
    dom.progressFill.style.width = pct+'%';
    dom.progressText.textContent = txt;
}

/* ═══ PAIR BUILDING ═══════════════════════════════════════════ */
function buildAndProcess() {
    const pdfs   = state.uploadedFiles.filter(f => f.type==='pdf');
    const images = state.uploadedFiles.filter(f => f.type==='image');

    let frontId = null, backId = null;
    if (pdfs.length > 0) {
        frontId = pdfs[0].id;   // server extracts both pages from PDF
    } else if (images.length > 0) {
        frontId = images[0].id;
        backId  = images[1]?.id || null;
    }

    if (!frontId) { showToast('No valid files to process', 'error'); return; }

    dom.stepConfig.hidden  = false;
    dom.stepPreview.hidden = false;
    dom.stepConfig.scrollIntoView({ behavior:'smooth', block:'start' });

    doProcess([{ front_id: frontId, back_id: backId }]);
}

/* ═══ PROCESS API ═════════════════════════════════════════════ */
async function doProcess(pairs) {
    // Show spinner above the frame — do NOT call hideCanvas() here
    // so an existing preview stays visible while the new one loads
    dom.spinner.hidden   = false;
    dom.spinnerMsg.textContent = 'Extracting document images…';
    dom.exportBar.hidden = true;
    dom.doneMsg.hidden   = true;
    dom.duplexTip.hidden = true;

    try {
        const resp = await fetch(APP_CONFIG.processEndpoint, {
            method:'POST',
            headers:{'Content-Type':'application/json'},
            body: JSON.stringify({ pairs, quality: state.quality }),
        });
        const data = await resp.json().catch(() => ({ success:false, error:'Server error '+resp.status }));

        if (data.error)  { dom.spinner.hidden=true; hideCanvas(); showToast('Error: '+data.error, 'error'); return; }
        if (!data.success||!data.cnics?.length) {
            dom.spinner.hidden=true;
            hideCanvas();
            showToast('Error: '+(data.errors?.[0]||'Processing failed – check server PHP logs'), 'error');
            return;
        }

        state.cnic = data.cnics[0];
        renderThumbs();
        // hideSpinner() is called inside drawPreview() AFTER canvas is painted
        drawPreview();

    } catch(err) { dom.spinner.hidden=true; hideCanvas(); showToast('Error: '+err.message, 'error'); }
}

/* ═══ CONFIG UI ═══════════════════════════════════════════════ */
function renderThumbs() {
    if (!state.cnic) return;
    if (state.cnic.front_preview) {
        dom.thumbFront.innerHTML = `<img src="${state.cnic.front_preview}" alt="Front side preview">`;
        dom.labelFront.textContent = 'Front ✓';
    }
    if (state.cnic.back_preview) {
        dom.thumbBack.innerHTML = `<img src="${state.cnic.back_preview}" alt="Back side preview">`;
        dom.labelBack.textContent = 'Back ✓';
    } else {
        dom.thumbBack.innerHTML = `<div class="no-side">No back detected</div>`;
        dom.labelBack.textContent = 'Back (none)';
    }
}

function bindConfig() {
    // Layout buttons
    [['layoutLR','left-right'], ['layoutTB','top-bottom'], ['layoutDuplex','duplex']].forEach(([id, val]) => {
        dom[id].addEventListener('click', () => {
            state.layout = val;
            dom.layoutLR.classList.toggle('active',    val==='left-right');
            dom.layoutTB.classList.toggle('active',    val==='top-bottom');
            dom.layoutDuplex.classList.toggle('active',val==='duplex');
            updateLayoutHint();
            drawPreview();
        });
    });

    // Copies
    dom.copiesMinus.addEventListener('click', () => { state.copies=Math.max(1,state.copies-1); dom.copiesInput.value=state.copies; drawPreview(); });
    dom.copiesPlus.addEventListener('click',  () => { state.copies=Math.min(16,state.copies+1); dom.copiesInput.value=state.copies; drawPreview(); });
    dom.copiesInput.addEventListener('change',() => { state.copies=Math.max(1,Math.min(16,parseInt(dom.copiesInput.value)||1)); dom.copiesInput.value=state.copies; drawPreview(); });

    // Sliders
    dom.widthSlider.addEventListener('input',   () => { state.widthPct=+dom.widthSlider.value;   dom.widthVal.textContent=state.widthPct+'%';     drawPreview(); });
    dom.spacingSlider.addEventListener('input', () => { state.spacingMm=+dom.spacingSlider.value; dom.spacingVal.textContent=state.spacingMm+'mm'; drawPreview(); });
    dom.innerSlider.addEventListener('input',   () => { state.innerMm=+dom.innerSlider.value;     dom.innerVal.textContent=state.innerMm+'mm';     drawPreview(); });

    dom.qualitySelect.addEventListener('change', () => { state.quality = dom.qualitySelect.value; });
}

function updateLayoutHint() {
    const hints = {
        'left-right': 'Front and back printed side-by-side on the same page. Each row = one copy.',
        'top-bottom': 'Front printed above, back below on the same page. Each pair = one copy.',
        'duplex':     'All fronts on Page 1, all backs on Page 2. Print both pages for double-sided output.',
    };
    const copiesHints = {
        'left-right': 'Number of front+back rows on the page.',
        'top-bottom': 'Number of front+back pairs stacked on the page.',
        'duplex':     'Number of fronts on page 1 (same number of backs on page 2).',
    };
    const badges = {
        'left-right': '⬛ Side by Side',
        'top-bottom': '⬛ Stacked',
        'duplex':     '⬛ Duplex / Double-Sided',
    };
    dom.layoutHint.textContent   = hints[state.layout];
    dom.copiesHint.textContent   = copiesHints[state.layout];
    dom.layoutBadge.textContent  = badges[state.layout];
    dom.duplexTip.hidden         = state.layout !== 'duplex';
    dom.page2Wrap.hidden         = state.layout !== 'duplex';
    dom.page1Label.textContent   = state.layout==='duplex' ? 'Page 1 – All Fronts' : 'Preview (A4)';
}

/* ═══ CANVAS PREVIEW ══════════════════════════════════════════ */
/*
  Screen canvas: 794×1123px ≈ A4 at 96dpi
  MM → px multiplier: 794 / 210 ≈ 3.78
*/
const MM = 794 / 210;   // mm to canvas-px
const PW = 794, PH = 1123, MARGIN = Math.round(10 * MM);

function drawPreview() {
    if (!state.cnic) return;

    const loadImg = src => new Promise(res => {
        if (!src) { res(null); return; }
        const img = new Image();
        img.onload  = () => res(img);
        img.onerror = () => res(null);
        img.src = src;
    });

    Promise.all([loadImg(state.cnic.front_preview), loadImg(state.cnic.back_preview)])
    .then(([front, back]) => {
        if (state.layout === 'duplex') {
            drawDuplex(front, back);
        } else {
            drawSinglePage(front, back, dom.canvas1, state.layout);
            dom.page2Wrap.hidden = true;
        }
        // Show canvas, hide placeholder and spinner only AFTER drawing is complete
        dom.previewHolder.hidden = true;
        dom.canvas1.hidden       = false;
        dom.spinner.hidden       = true;   // hide spinner here, after canvas is ready
        dom.exportBar.hidden     = false;
        updateLayoutHint();
    });
}

function drawSinglePage(front, back, canvas, layout) {
    canvas.width  = PW;
    canvas.height = PH;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, PW, PH);

    const avW      = PW - MARGIN*2;
    const innerGap = Math.round(state.innerMm * MM);
    const rowGap   = Math.round(state.spacingMm * MM);
    const aspect   = (state.cnic.front_dims?.width||856) / (state.cnic.front_dims?.height||540);

    let unitW, unitH, rowH;

    if (layout === 'left-right') {
        // Each row: [front | gap | back] horizontally
        const totalW = Math.round(avW * state.widthPct / 100);
        unitW = Math.round((totalW - innerGap) / 2);
        unitH = Math.round(unitW / aspect);
        rowH  = unitH;
        const xStart = MARGIN + Math.round((avW - totalW) / 2);

        for (let i = 0; i < state.copies; i++) {
            const y = MARGIN + i * (rowH + rowGap);
            if (y + rowH > PH - MARGIN) break;
            drawCard(ctx, front, xStart, y, unitW, unitH, 'FRONT');
            drawCard(ctx, back,  xStart + unitW + innerGap, y, unitW, unitH, 'BACK');
        }

    } else {
        // top-bottom: each row: front stacked above back
        unitW = Math.round(avW * state.widthPct / 100);
        unitH = Math.round(unitW / aspect);
        rowH  = unitH * 2 + innerGap;
        const xStart = MARGIN + Math.round((avW - unitW) / 2);

        for (let i = 0; i < state.copies; i++) {
            const y = MARGIN + i * (rowH + rowGap);
            if (y + rowH > PH - MARGIN) break;
            drawCard(ctx, front, xStart, y, unitW, unitH, 'FRONT');
            drawCard(ctx, back,  xStart, y + unitH + innerGap, unitW, unitH, 'BACK');
        }
    }

    // Page border hint
    ctx.strokeStyle = '#e2e8f0';
    ctx.lineWidth = 1;
    ctx.strokeRect(0.5, 0.5, PW-1, PH-1);
}

function drawDuplex(front, back) {
    // Page 1: all fronts arranged in grid; Page 2: all backs in same positions
    dom.page2Wrap.hidden = false;

    // Draw page 1 (all fronts)
    drawDuplexPage(dom.canvas1, front, 'FRONT');
    // Draw page 2 (all backs)
    drawDuplexPage(dom.canvas2, back,  'BACK');

    dom.canvas2.hidden = false;
}

function drawDuplexPage(canvas, img, label) {
    canvas.width  = PW;
    canvas.height = PH;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, PW, PH);

    const avW    = PW - MARGIN*2;
    const rowGap = Math.round(state.spacingMm * MM);
    const aspect = (state.cnic.front_dims?.width||856) / (state.cnic.front_dims?.height||540);
    const unitW  = Math.round(avW * state.widthPct / 100);
    const unitH  = Math.round(unitW / aspect);
    const xStart = MARGIN + Math.round((avW - unitW) / 2);

    for (let i = 0; i < state.copies; i++) {
        const y = MARGIN + i * (unitH + rowGap);
        if (y + unitH > PH - MARGIN) break;
        drawCard(ctx, img, xStart, y, unitW, unitH, label);
    }

    ctx.strokeStyle = '#e2e8f0';
    ctx.lineWidth = 1;
    ctx.strokeRect(0.5, 0.5, PW-1, PH-1);
}

function drawCard(ctx, img, x, y, w, h, label) {
    if (img) {
        ctx.drawImage(img, x, y, w, h);
        ctx.strokeStyle = '#cbd5e1';
        ctx.lineWidth   = 1;
        ctx.strokeRect(x+0.5, y+0.5, w-1, h-1);
    } else {
        ctx.fillStyle = '#f1f5f9';
        ctx.fillRect(x, y, w, h);
        ctx.strokeStyle = '#cbd5e1';
        ctx.lineWidth   = 1;
        ctx.setLineDash([4,3]);
        ctx.strokeRect(x+0.5, y+0.5, w-1, h-1);
        ctx.setLineDash([]);
        ctx.fillStyle    = '#94a3b8';
        ctx.font         = Math.max(10, Math.round(h*0.13))+'px Inter,sans-serif';
        ctx.textAlign    = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('No '+label, x+w/2, y+h/2);
    }
}

function hideCanvas()  { dom.canvas1.hidden=true; dom.previewHolder.hidden=false; }
function showSpinner(m){ dom.spinner.hidden=false; dom.spinnerMsg.textContent=m||''; }
function hideSpinner() { dom.spinner.hidden=true; }

/* ═══ EXPORT ══════════════════════════════════════════════════ */
function bindExport() {
    dom.btnPDF.addEventListener('click',  () => doExport('pdf'));
    dom.btnPNG.addEventListener('click',  () => doExport('png'));
    dom.btnJPG.addEventListener('click',  () => doExport('jpg'));
    dom.btnPrint.addEventListener('click', doPrint);
    dom.btnRestart.addEventListener('click', doRestart);
}

async function doExport(fmt) {
    if (!state.cnic) { showToast('Nothing to export', 'warning'); return; }
    const btn = { pdf:dom.btnPDF, png:dom.btnPNG, jpg:dom.btnJPG }[fmt];
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.textContent = '⏳ Generating…';
    dom.doneMsg.hidden = true;

    try {
        const resp = await fetch(APP_CONFIG.exportEndpoint, {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({
                format:     fmt,
                quality:    state.quality,
                layout:     state.layout,
                copies:     state.copies,
                width_pct:  state.widthPct,
                spacing_mm: state.spacingMm,
                inner_mm:   state.innerMm,
                cnics: [{ front_file: state.cnic.front_file, back_file: state.cnic.back_file }],
            }),
        });
        if (!resp.ok) {
            const e = await resp.json().catch(()=>({}));
            throw new Error(e.error || 'Export failed (HTTP '+resp.status+')');
        }
        const blob = await resp.blob();
        const url  = URL.createObjectURL(blob);
        const a    = document.createElement('a');
        a.href = url; a.download = 'idcard_'+dateStamp()+'.'+fmt;
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        URL.revokeObjectURL(url);

        dom.doneMsg.hidden = false;
        dom.doneMsg.textContent = '✅ '+fmt.toUpperCase()+' exported! You can export again in another format, or click "Start Over" to process another document.';
        showToast('✓ '+fmt.toUpperCase()+' downloaded!', 'success');

    } catch(err) {
        showToast('Export failed: '+err.message, 'error');
    } finally {
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}

function doPrint() {
    if (!state.cnic) { showToast('Nothing to print', 'warning'); return; }

    let pages = '';
    // Page 1 always
    pages += `<div class="pg"><img src="${dom.canvas1.toDataURL('image/png')}"></div>`;
    // Page 2 for duplex
    if (state.layout === 'duplex') {
        pages += `<div class="pg"><img src="${dom.canvas2.toDataURL('image/png')}"></div>`;
    }

    const win = window.open('','_blank');
    win.document.write(`<!DOCTYPE html><html><head><title>ID Card Print</title>
<style>*{margin:0;padding:0;box-sizing:border-box;}
@page{size:A4 portrait;margin:0;}
body{width:210mm;}
.pg{page-break-after:always;width:210mm;}
.pg:last-child{page-break-after:auto;}
img{width:210mm;display:block;}
</style></head><body>${pages}
<script>window.onload=()=>{window.print();setTimeout(()=>window.close(),1500);}<\/script>
</body></html>`);
    win.document.close();

    dom.doneMsg.hidden = false;
    dom.doneMsg.textContent = '✅ Print dialog opened! Click "Start Over" to process another document.';
}

function doRestart() {
    // 1. Clear server files
    clearServerFiles();

    // 2. Reset all state
    state.queuedFiles   = [];
    state.uploadedFiles = [];
    state.cnic          = null;
    state.copies        = 1;
    state.layout        = 'left-right';
    state.widthPct      = 85;
    state.spacingMm     = 6;
    state.innerMm       = 4;

    // 3. Reset upload UI
    dom.fileQueue.innerHTML   = '';
    dom.uploadBtn.disabled    = true;
    dom.clearBtn.hidden       = true;
    dom.uploadProgress.hidden = true;
    setProgress(0, '');

    // 4. Hide config & preview sections
    dom.stepConfig.hidden  = true;
    dom.stepPreview.hidden = true;
    dom.exportBar.hidden   = true;
    dom.doneMsg.hidden     = true;
    dom.duplexTip.hidden   = true;
    dom.page2Wrap.hidden   = true;

    // 5. Reset canvas
    hideCanvas();
    const ctx1 = dom.canvas1.getContext('2d');
    ctx1.clearRect(0,0,dom.canvas1.width,dom.canvas1.height);
    const ctx2 = dom.canvas2.getContext('2d');
    ctx2.clearRect(0,0,dom.canvas2.width,dom.canvas2.height);

    // 6. Reset thumbs
    dom.thumbFront.innerHTML = '<div class="no-side">—</div>';
    dom.thumbBack.innerHTML  = '<div class="no-side">—</div>';
    dom.labelFront.textContent = 'Front';
    dom.labelBack.textContent  = 'Back';

    // 7. Reset controls
    dom.copiesInput.value   = 1;
    dom.widthSlider.value   = 85;  dom.widthVal.textContent   = '85%';
    dom.spacingSlider.value = 6;   dom.spacingVal.textContent = '6mm';
    dom.innerSlider.value   = 4;   dom.innerVal.textContent   = '4mm';
    dom.layoutLR.classList.add('active');
    dom.layoutTB.classList.remove('active');
    dom.layoutDuplex.classList.remove('active');

    window.scrollTo({ top:0, behavior:'smooth' });
    showToast('Ready — upload a new document', 'success');
}

/* ═══ UTILS ═══════════════════════════════════════════════════ */
let _tt = null;
function showToast(msg, type='info') {
    dom.toast.textContent = msg;
    dom.toast.className = 'toast show'+(type!=='info'?' '+type:'');
    clearTimeout(_tt);
    _tt = setTimeout(()=>dom.toast.classList.remove('show'), 4000);
}
function fmtBytes(b) {
    if (b<1024) return b+' B';
    if (b<1048576) return (b/1024).toFixed(1)+' KB';
    return (b/1048576).toFixed(1)+' MB';
}
function truncate(s,n) { return (!s||s.length<=n)?s:s.substring(0,n-1)+'…'; }
function escHtml(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function dateStamp() {
    const d=new Date();
    return [d.getFullYear(),String(d.getMonth()+1).padStart(2,'0'),String(d.getDate()).padStart(2,'0'),'_',String(d.getHours()).padStart(2,'0'),String(d.getMinutes()).padStart(2,'0')].join('');
}
