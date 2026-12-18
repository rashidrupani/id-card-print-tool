<?php
session_start();
if (!isset($_SESSION['uploaded_files']))  $_SESSION['uploaded_files']  = [];
if (!isset($_SESSION['processed_files'])) $_SESSION['processed_files'] = [];
require_once 'includes/config.php';
require_once 'includes/cleanup.php';
// Daily cleanup (at CLEANUP_TIME). Fallback for hosts without cron – see cron/cleanup.php
run_scheduled_cleanup();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>ID Card Print Layout Tool – CNIC, Driving Licence, Passport Size Cards</title>
<meta name="description" content="Free online tool to arrange identity card scans (CNIC, driving licence, passport receipts, NTN cards) onto a printable A4 layout. Upload PDF or image, choose layout, set copies, export print-ready PDF, PNG or JPG instantly.">
<meta name="keywords" content="CNIC print layout, ID card print tool, driving licence print, CNIC front back print, A4 ID card layout, CNIC merger, print CNIC on A4">
<link rel="stylesheet" href="assets/css/style.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>

<header class="app-header">
    <div class="header-inner">
        <div class="logo">
            <svg width="30" height="30" viewBox="0 0 32 32" fill="none" aria-hidden="true"><rect width="32" height="32" rx="8" fill="#2563EB"/><rect x="4" y="9" width="11" height="7" rx="1.5" fill="white" opacity=".9"/><rect x="17" y="9" width="11" height="7" rx="1.5" fill="white" opacity=".55"/><rect x="4" y="19" width="24" height="1.5" rx=".75" fill="white" opacity=".35"/><rect x="4" y="22" width="16" height="1.5" rx=".75" fill="white" opacity=".35"/></svg>
            <span>ID Card Print Tool</span>
        </div>
        <span class="tagline">Upload · Arrange · Print</span>
    </div>
</header>

<section class="hero-section" aria-label="About this tool">
    <div class="hero-inner">
        <h1 class="hero-title">Print ID Cards on A4 – CNIC, Driving Licence &amp; More</h1>
        <p class="hero-desc">Upload any identity document scan — <strong>CNIC</strong>, <strong>driving licence</strong>, <strong>passport receipt</strong>, <strong>NTN card</strong> — and instantly arrange front &amp; back onto a print-ready A4 layout. Print multiple copies per page, or use duplex mode to get the front on one side and back on the other — just like a real photocopier.</p>
        <div class="hero-features">
            <span>✅ PDF &amp; image support</span>
            <span>✅ Multiple copies per page</span>
            <span>✅ Duplex / double-sided print</span>
            <span>✅ Export PDF · PNG · JPG</span>
            <span>✅ Free, no registration</span>
            <span>✅ Files auto-deleted daily at <?= htmlspecialchars(CLEANUP_TIME) ?></span>
        </div>
    </div>
</section>

<main class="app-main">

    <!-- STEP 1 -->
    <section class="card" id="step-upload">
        <div class="card-head"><span class="badge">1</span><h2>Upload Your Document</h2></div>
        <div class="card-body">

            <div id="serverBanner" class="server-banner" style="display:none">⚠️ <span id="serverMsg"></span> <a href="api/check.php" target="_blank">Diagnostics →</a></div>

            <div class="drop-zone" id="dropZone" role="button" tabindex="0" aria-label="Drop files here or click Browse">
                <svg width="44" height="44" viewBox="0 0 44 44" fill="none" aria-hidden="true"><circle cx="22" cy="22" r="21" stroke="#CBD5E1" stroke-width="1.5"/><path d="M22 30V14M22 14l-6 6M22 14l6 6" stroke="#94A3B8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><rect x="13" y="32" width="18" height="2" rx="1" fill="#CBD5E1"/></svg>
                <p class="drop-title">Drag &amp; drop here</p>
                <p class="drop-sub"><strong>PDF:</strong> page 1 = front, page 2 = back &nbsp;|&nbsp; <strong>Images:</strong> JPG or PNG (front first, back second)</p>
                <button type="button" class="btn btn-outline" id="browseBtn">Browse Files</button>
                <input type="file" id="fileInput" multiple accept=".pdf,.jpg,.jpeg,.png" hidden>
            </div>

            <ul class="hints-list">
                <li>📄 <strong>PDF</strong> — 2-page PDF: page 1 treated as front, page 2 as back automatically</li>
                <li>🖼️ <strong>Images</strong> — select front image first, back image second</li>
                <li>🪪 Works with CNIC, driving licence, NTN card, student ID, passport receipt &amp; more</li>
                <li>🔒 Temporary files are deleted from the server automatically every day at <?= htmlspecialchars(CLEANUP_TIME) ?></li>
            </ul>

            <div id="fileQueue" class="file-queue"></div>

            <div id="uploadProgress" class="progress-wrap" hidden>
                <div class="progress-bar"><div class="progress-fill" id="progressFill"></div></div>
                <p id="progressText" class="progress-text">Uploading…</p>
            </div>

            <div class="upload-actions">
                <button type="button" class="btn btn-primary btn-lg" id="uploadBtn" disabled>Process &amp; Continue →</button>
                <button type="button" class="btn btn-ghost" id="clearBtn" hidden>🗑 Clear &amp; Delete Files</button>
            </div>
        </div>
    </section>

    <!-- STEP 2 -->
    <section class="card" id="step-config" hidden>
        <div class="card-head"><span class="badge">2</span><h2>Configure Layout</h2></div>
        <div class="card-body">

            <div class="sides-row">
                <div class="side-box">
                    <div class="side-thumb" id="thumbFront"><div class="no-side">—</div></div>
                    <span class="side-label" id="labelFront">Front</span>
                </div>
                <div class="sides-arrow" aria-hidden="true">+</div>
                <div class="side-box">
                    <div class="side-thumb" id="thumbBack"><div class="no-side">—</div></div>
                    <span class="side-label" id="labelBack">Back</span>
                </div>
                <div class="sides-arrow" aria-hidden="true">=</div>
                <div class="side-result">
                    <svg width="54" height="42" viewBox="0 0 54 42" fill="none" aria-hidden="true"><rect x="1" y="1" width="24" height="40" rx="3" fill="#DBEAFE" stroke="#93C5FD" stroke-width="1.5"/><rect x="29" y="1" width="24" height="40" rx="3" fill="#EDE9FE" stroke="#A78BFA" stroke-width="1.5"/><text x="13" y="25" text-anchor="middle" fill="#3B82F6" font-size="9" font-family="sans-serif">F</text><text x="41" y="25" text-anchor="middle" fill="#7C3AED" font-size="9" font-family="sans-serif">B</text></svg>
                    <span class="side-label">Merged</span>
                </div>
            </div>

            <div class="config-grid">

                <div class="ctrl-group full-width">
                    <label class="ctrl-label">Print Layout</label>
                    <div class="layout-btns">
                        <button type="button" class="btn-tog active" id="layoutLR">
                            <svg width="44" height="30" viewBox="0 0 44 30" aria-hidden="true"><rect x="1" y="1" width="19" height="28" rx="2" fill="#BFDBFE" stroke="#3B82F6" stroke-width="1.5"/><rect x="24" y="1" width="19" height="28" rx="2" fill="#EDE9FE" stroke="#A78BFA" stroke-width="1.5"/><text x="10.5" y="19" text-anchor="middle" fill="#2563EB" font-size="9" font-family="sans-serif">F</text><text x="33.5" y="19" text-anchor="middle" fill="#7C3AED" font-size="9" font-family="sans-serif">B</text></svg>
                            <span>Left / Right</span>
                            <small>Front left · Back right (same page)</small>
                        </button>
                        <button type="button" class="btn-tog" id="layoutTB">
                            <svg width="44" height="30" viewBox="0 0 44 30" aria-hidden="true"><rect x="1" y="1" width="42" height="12" rx="2" fill="#BFDBFE" stroke="#3B82F6" stroke-width="1.5"/><rect x="1" y="17" width="42" height="12" rx="2" fill="#EDE9FE" stroke="#A78BFA" stroke-width="1.5"/><text x="22" y="11" text-anchor="middle" fill="#2563EB" font-size="7" font-family="sans-serif">FRONT</text><text x="22" y="27" text-anchor="middle" fill="#7C3AED" font-size="7" font-family="sans-serif">BACK</text></svg>
                            <span>Top / Bottom</span>
                            <small>Front top · Back bottom (same page)</small>
                        </button>
                        <button type="button" class="btn-tog" id="layoutDuplex">
                            <svg width="44" height="30" viewBox="0 0 44 30" aria-hidden="true"><rect x="1" y="1" width="19" height="28" rx="2" fill="#BFDBFE" stroke="#3B82F6" stroke-width="1.5"/><text x="10.5" y="14" text-anchor="middle" fill="#2563EB" font-size="7" font-family="sans-serif">F</text><text x="10.5" y="23" text-anchor="middle" fill="#2563EB" font-size="6" font-family="sans-serif">×N</text><rect x="24" y="1" width="19" height="28" rx="2" fill="#FEF3C7" stroke="#F59E0B" stroke-width="1.5" stroke-dasharray="3 2"/><text x="33.5" y="14" text-anchor="middle" fill="#B45309" font-size="7" font-family="sans-serif">B</text><text x="33.5" y="23" text-anchor="middle" fill="#B45309" font-size="6" font-family="sans-serif">×N</text></svg>
                            <span>Duplex / Double-sided</span>
                            <small>All fronts on pg 1 · All backs on pg 2</small>
                        </button>
                    </div>
                    <p id="layoutHint" class="ctrl-hint layout-hint">Front and back printed side-by-side. Each row = one copy.</p>
                </div>

                <div class="ctrl-group">
                    <label class="ctrl-label">Copies</label>
                    <div class="num-wrap">
                        <button type="button" class="num-btn" id="copiesMinus">−</button>
                        <input type="number" id="copiesInput" value="1" min="1" max="16" class="num-input">
                        <button type="button" class="num-btn" id="copiesPlus">+</button>
                    </div>
                    <p class="ctrl-hint" id="copiesHint">Number of times front+back is repeated on the page.</p>
                </div>

                <div class="ctrl-group">
                    <label class="ctrl-label">Card width</label>
                    <div class="slider-row">
                        <input type="range" id="widthSlider" min="40" max="100" value="85" class="slider">
                        <span id="widthVal" class="slider-val">85%</span>
                    </div>
                </div>

                <div class="ctrl-group">
                    <label class="ctrl-label">Spacing between copies</label>
                    <div class="slider-row">
                        <input type="range" id="spacingSlider" min="0" max="25" value="6" class="slider">
                        <span id="spacingVal" class="slider-val">6mm</span>
                    </div>
                    <p class="ctrl-hint">Vertical gap between each repeated copy row</p>
                </div>

                <div class="ctrl-group">
                    <label class="ctrl-label">Gap between front &amp; back</label>
                    <div class="slider-row">
                        <input type="range" id="innerSlider" min="0" max="20" value="4" class="slider">
                        <span id="innerVal" class="slider-val">4mm</span>
                    </div>
                </div>

                <div class="ctrl-group">
                    <label class="ctrl-label" for="qualitySelect">Export quality</label>
                    <select id="qualitySelect" class="select-input">
                        <option value="high">High – 300 DPI (print ready)</option>
                        <option value="medium" selected>Medium – 150 DPI</option>
                        <option value="low">Low – 72 DPI (screen only)</option>
                    </select>
                </div>

            </div>
        </div>
    </section>

    <!-- STEP 3 -->
    <section class="card" id="step-preview" hidden>
        <div class="card-head">
            <span class="badge">3</span>
            <h2>Preview &amp; Export</h2>
            <span id="layoutBadge" class="layout-badge"></span>
        </div>
        <div class="card-body">

            <div id="previewPages" class="preview-pages">
                <div class="preview-page-wrap">
                    <p class="page-label" id="page1Label">Preview</p>
                    <!-- Spinner sits OUTSIDE the frame so it never overlaps the canvas -->
                    <div id="spinner" class="spinner-wrap" hidden>
                        <div class="spinner"></div>
                        <p id="spinnerMsg">Processing…</p>
                    </div>
                    <div class="preview-frame" id="previewFrame">
                        <div id="previewHolder" class="preview-placeholder"><p>Preview will appear here after upload</p></div>
                        <canvas id="previewCanvas" hidden></canvas>
                    </div>
                </div>
                <div class="preview-page-wrap" id="page2Wrap" hidden>
                    <p class="page-label">Page 2 – Back side <em>(flip paper, re-insert, print)</em></p>
                    <div class="preview-frame">
                        <canvas id="previewCanvas2"></canvas>
                    </div>
                </div>
            </div>

            <div id="exportBar" class="export-bar" hidden>
                <span class="export-label">Download:</span>
                <button type="button" class="btn btn-export" id="btnPDF">📄 PDF (A4)</button>
                <button type="button" class="btn btn-export" id="btnPNG">🖼 PNG</button>
                <button type="button" class="btn btn-export" id="btnJPG">🖼 JPG</button>
                <button type="button" class="btn btn-print" id="btnPrint">🖨 Print</button>
            </div>

            <div id="duplexTip" class="duplex-tip" hidden>
                💡 <strong>Duplex printing tip:</strong> Print page 1 (all fronts), then flip the paper and re-insert into your printer, and print page 2 (all backs). The backs will align exactly with the fronts.
            </div>

            <div id="doneMsg" class="done-msg" hidden></div>

            <div class="restart-wrap">
                <button type="button" class="btn btn-restart" id="btnRestart">↺ Start Over / Process New Document</button>
            </div>
        </div>
    </section>

    <!-- HOW IT WORKS + SUPPORTED DOCS -->
    <section class="info-section" aria-label="How it works">
        <h2 class="info-heading">How to Use This Tool</h2>
        <div class="info-steps">
            <div class="info-step"><span class="info-num">1</span><h3>Upload</h3><p>Upload a 2-page PDF (front &amp; back) or two JPG/PNG images. The tool auto-detects front and back sides.</p></div>
            <div class="info-step"><span class="info-num">2</span><h3>Configure</h3><p>Pick layout (left/right, top/bottom, or duplex), set number of copies per page, card size, and spacing.</p></div>
            <div class="info-step"><span class="info-num">3</span><h3>Export or Print</h3><p>Download print-ready PDF, PNG or JPG — or click Print to open the browser print dialog directly.</p></div>
        </div>
        <div class="info-usecases">
            <h3>Supported Document Types</h3>
            <ul>
                <li>🪪 Pakistan CNIC (National Identity Card) – front &amp; back</li>
                <li>🚗 Driving Licence</li>
                <li>📘 Passport biographic page or passport-size photo receipt</li>
                <li>🏦 NTN / STRN cards, FBR registration cards</li>
                <li>🎓 Student / university / employee ID cards</li>
                <li>📋 Any wallet-size CR80 / ISO ID-1 format card</li>
            </ul>
        </div>
    </section>

    <!-- DEVELOPER / ABOUT SECTION -->
    <section class="dev-section" aria-label="About the developer">
        <div class="dev-inner">
            <div class="dev-avatar" aria-hidden="true">RR</div>
            <div class="dev-info">
                <p class="dev-built">Built &amp; designed by</p>
                <h2 class="dev-name">Rashid Rupani</h2>
                <p class="dev-studio">
                    <a href="https://ouchh.com" target="_blank" rel="noopener noreferrer" class="dev-studio-link">
                        Ouchh.com Studio
                    </a>
                </p>
                <p class="dev-bio">
                    Full-stack developer &amp; creative technologist based in Pakistan. Building useful tools,
                    digital products, and open-source projects. This tool is free to use — no sign-up, no ads,
                    no data stored.
                </p>
                <div class="dev-socials" aria-label="Social media links">
                    <a href="https://ouchh.com" target="_blank" rel="noopener noreferrer" class="social-link" title="Ouchh.com Studio">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                        ouchh.com
                    </a>
                    <a href="https://github.com/rashidrupani" target="_blank" rel="noopener noreferrer" class="social-link" title="GitHub">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.531 1.032 1.531 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0 1 12 6.844a9.59 9.59 0 0 1 2.504.337c1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.02 10.02 0 0 0 22 12.017C22 6.484 17.522 2 12 2z"/></svg>
                        GitHub
                    </a>
                    <a href="https://www.linkedin.com/in/rashidrupani/" target="_blank" rel="noopener noreferrer" class="social-link" title="LinkedIn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
                        LinkedIn
                    </a>
                    <a href="https://www.instagram.com/rashidrupani" target="_blank" rel="noopener noreferrer" class="social-link" title="Instagram">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/></svg>
                        Instagram
                    </a>
                    <a href="https://www.tiktok.com/@rashid.rupani" target="_blank" rel="noopener noreferrer" class="social-link" title="TikTok">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 0 0-.79-.05 6.34 6.34 0 0 0-6.34 6.34 6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.33-6.34V8.69a8.18 8.18 0 0 0 4.78 1.52V6.76a4.85 4.85 0 0 1-1.01-.07z"/></svg>
                        TikTok
                    </a>
                </div>
            </div>
        </div>
    </section>

</main>

<!-- FOOTER -->
<footer class="app-footer">
    <div class="footer-inner">
        <div class="footer-left">
            <div class="logo footer-logo">
                <svg width="22" height="22" viewBox="0 0 32 32" fill="none" aria-hidden="true"><rect width="32" height="32" rx="8" fill="#2563EB"/><rect x="4" y="9" width="11" height="7" rx="1.5" fill="white" opacity=".9"/><rect x="17" y="9" width="11" height="7" rx="1.5" fill="white" opacity=".55"/><rect x="4" y="19" width="24" height="1.5" rx=".75" fill="white" opacity=".35"/><rect x="4" y="22" width="16" height="1.5" rx=".75" fill="white" opacity=".35"/></svg>
                <span>ID Card Print Tool</span>
            </div>
            <p class="footer-copy">Free to use. No sign-up. Temporary files are cleared daily.</p>
        </div>
        <div class="footer-right">
            <p class="footer-dev">Developed by <a href="https://ouchh.com" target="_blank" rel="noopener noreferrer">Rashid Rupani</a> · <a href="https://ouchh.com" target="_blank" rel="noopener noreferrer">Ouchh.com Studio</a></p>
            <div class="footer-socials">
                <a href="https://ouchh.com"                             target="_blank" rel="noopener noreferrer" title="Website">🌐</a>
                <a href="https://github.com/rashidrupani"               target="_blank" rel="noopener noreferrer" title="GitHub">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.531 1.032 1.531 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0 1 12 6.844a9.59 9.59 0 0 1 2.504.337c1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.02 10.02 0 0 0 22 12.017C22 6.484 17.522 2 12 2z"/></svg>
                </a>
                <a href="https://www.linkedin.com/in/rashidrupani/"     target="_blank" rel="noopener noreferrer" title="LinkedIn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
                </a>
                <a href="https://www.instagram.com/rashidrupani"        target="_blank" rel="noopener noreferrer" title="Instagram">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/></svg>
                </a>
                <a href="https://www.tiktok.com/@rashid.rupani"         target="_blank" rel="noopener noreferrer" title="TikTok">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-2.88 2.5 2.89 2.89 0 0 1-2.89-2.89 2.89 2.89 0 0 1 2.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 0 0-.79-.05 6.34 6.34 0 0 0-6.34 6.34 6.34 6.34 0 0 0 6.34 6.34 6.34 6.34 0 0 0 6.33-6.34V8.69a8.18 8.18 0 0 0 4.78 1.52V6.76a4.85 4.85 0 0 1-1.01-.07z"/></svg>
                </a>
            </div>
        </div>
    </div>
</footer>

<div id="toast" class="toast" role="alert" aria-live="assertive"></div>

<script>
const APP_CONFIG = {
    maxFileSizeMB:   <?php echo MAX_FILE_SIZE_MB; ?>,
    maxFiles:        <?php echo MAX_FILES_PER_BATCH; ?>,
    uploadEndpoint:  'api/upload.php',
    processEndpoint: 'api/process.php',
    exportEndpoint:  'api/export.php',
    clearEndpoint:   'api/clear.php',
};
</script>
<script src="assets/vendor/pdfjs/pdf.min.js?v=<?= @filemtime(__DIR__ . '/assets/vendor/pdfjs/pdf.min.js') ?: 1 ?>"></script>
<script src="assets/js/app.js?v=<?= @filemtime(__DIR__ . '/assets/js/app.js') ?: 1 ?>"></script>
</body>
</html>
