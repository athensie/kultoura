/*
 * Analytics PDF report (the Excel download stays for raw numbers).
 * Built in the browser from what the analytics page already shows: the date range, headline KPIs,
 * descriptive / predictive / prescriptive analytics, then every tab's charts (re-drawn at print size)
 * with each card's note, interpretation and suggestion. jsPDF is loaded only when the button is clicked.
 */
(function () {
  const JSPDF_URL = 'https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js';
  const GREEN = [44, 74, 46];
  const TEXT = [36, 48, 40];
  const MUTED = [102, 116, 106];
  const LINE = [214, 222, 212];

  function loadJsPdf() {
    if (window.jspdf && window.jspdf.jsPDF) return Promise.resolve(window.jspdf.jsPDF);
    return new Promise((resolve, reject) => {
      const script = document.createElement('script');
      script.src = JSPDF_URL;
      script.onload = () => (window.jspdf && window.jspdf.jsPDF ? resolve(window.jspdf.jsPDF) : reject(new Error('PDF library did not load')));
      script.onerror = () => reject(new Error('Could not load the PDF library. Check the internet connection and try again.'));
      document.head.appendChild(script);
    });
  }

  // The PDF's built-in fonts only cover Latin-1, so swap typographic symbols for plain ones.
  function clean(value) {
    return String(value ?? '').split('\\/').join('/')   // AI text sometimes keeps JSON's escaped slash ("Directions\/map")
      .replace(/[\u2000-\u200A\u202F\u205F\u3000]/g, ' ').replace(/[\u200B-\u200D\u2060\uFEFF]/g, '').replace(/[\u2010\u2011]/g, '-')
      .replace(/[\u201C\u201D\u201E]/g, '"').replace(/[\u2018\u2019]/g, "'")
      .replace(/[\u2013\u2014\u2212]/g, '-').replace(/\u2026/g, '...')
      .replace(/\u2248/g, '~').replace(/\u2605/g, '*').replace(/\u25B2/g, '+').replace(/\u25BC/g, '-')
      .replace(/\u2192/g, '->').replace(/\u20B1/g, 'PHP ').replace(/\u2265/g, '>=').replace(/\u2264/g, '<=')
      .replace(/[^\x09\x0A\x0D\x20-\x7E\xA0-\xFF]/g, '')
      .replace(/[ \t]+/g, ' ').replace(/\s*\n\s*/g, '\n').trim();
  }
  // Visible text with a space between nested elements ("Name" + "12 views" -> "Name 12 views"); skips icons.
  function textOf(element) {
    if (!element) return '';
    let out = '';
    element.childNodes.forEach(node => {
      if (node.nodeType === 3) out += node.nodeValue;
      else if (node.nodeType === 1 && node.getAttribute('aria-hidden') !== 'true' && node.tagName.toLowerCase() !== 'svg') out += ` ${textOf(node)} `;
    });
    return out;
  }
  const oneLine = element => clean(textOf(element)).replace(/\n/g, ' ').replace(/\s+([.,:;)])/g, '$1').replace(/\(\s+/g, '(');

  function createWriter(doc) {
    const page = { width: doc.internal.pageSize.getWidth(), height: doc.internal.pageSize.getHeight() };
    const margin = 14;
    const contentWidth = page.width - margin * 2;
    let y = margin;
    const writer = {
      margin, contentWidth, page,
      get y() { return y; }, set y(value) { y = value; },
      ensure(height) { if (y + height > page.height - 14) { doc.addPage(); y = margin; } },
      text(value, { size = 9.5, bold = false, color = TEXT, indent = 0, gap = 1.6, lineHeight = 1.35 } = {}) {
        const text = clean(value);
        if (!text) return;
        doc.setFont('helvetica', bold ? 'bold' : 'normal');
        doc.setFontSize(size);
        doc.setTextColor(...color);
        const lineMm = size * 0.3528 * lineHeight;
        doc.splitTextToSize(text, contentWidth - indent).forEach(line => {
          writer.ensure(lineMm);
          doc.text(line, margin + indent, y + size * 0.3528);
          y += lineMm;
        });
        y += gap;
      },
      bullet(value, options = {}) {
        const text = clean(value);
        if (!text) return;
        writer.ensure(5);
        doc.setFillColor(...GREEN);
        doc.circle(margin + 1.6 + (options.indent || 0), y + 1.9, 0.6, 'F');
        writer.text(text, { ...options, indent: (options.indent || 0) + 4.5, gap: options.gap ?? 0.8 });
      },
      heading(value, level = 1) {
        const size = level === 1 ? 14 : (level === 2 ? 11.5 : 10);
        writer.ensure(level === 1 ? 22 : 14);
        if (level === 1) {
          y += 2;
          doc.setDrawColor(...GREEN); doc.setLineWidth(0.6);
          doc.line(margin, y, margin + contentWidth, y);
          y += 3;
        }
        writer.text(value, { size, bold: true, color: level === 3 ? TEXT : GREEN, gap: level === 1 ? 2.5 : 1.5 });
      },
      rule() { writer.ensure(4); doc.setDrawColor(...LINE); doc.setLineWidth(0.25); doc.line(margin, y, margin + contentWidth, y); y += 3.5; },
      space(mm) { y += mm; }
    };
    return writer;
  }

  // Re-draw a chart off-screen at a fixed print size, on white, and return it as an image.
  function chartImage(canvas, widthPx, heightPx) {
    const source = window.Chart && window.Chart.getChart(canvas);
    if (!source) return null;
    const holder = document.createElement('div');
    holder.style.cssText = `position:fixed;left:-20000px;top:0;width:${widthPx}px;height:${heightPx}px;`;
    const target = document.createElement('canvas');
    target.width = widthPx; target.height = heightPx;
    target.style.width = `${widthPx}px`; target.style.height = `${heightPx}px`;
    holder.appendChild(target);
    document.body.appendChild(holder);
    const config = source.config;
    const whiteBackground = { id: 'pdfWhiteBackground', beforeDraw(chart) { const ctx = chart.ctx; ctx.save(); ctx.globalCompositeOperation = 'destination-over'; ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, chart.width, chart.height); ctx.restore(); } };
    let copy = null;
    try {
      copy = new window.Chart(target, {
        type: config.type,
        data: { labels: (config.data.labels || []).slice(), datasets: (config.data.datasets || []).map(dataset => ({ ...dataset, data: (dataset.data || []).slice() })) },
        options: { ...config.options, responsive: false, maintainAspectRatio: false, animation: false, devicePixelRatio: 2, onClick: undefined },
        plugins: (config.plugins || []).filter(plugin => plugin && plugin.id !== 'pinnedValueAxis').concat(whiteBackground)
      });
      return target.toDataURL('image/jpeg', 0.92);
    } catch (error) {
      console.error('Chart could not be drawn for the PDF:', error);
      return null;
    } finally {
      if (copy) copy.destroy();
      holder.remove();
    }
  }

  // Colour between white and the theme green by a 0-1 strength (heatmaps, calendar).
  const shade = strength => [255, 255, 255].map((white, i) => Math.round(white + (GREEN[i] - white) * Math.max(0, Math.min(1, strength))));

  function drawHeatmap(doc, w, element) {
    const cells = Array.from(element.querySelectorAll('.aw-heatmap-cell'));
    if (cells.length !== 168) return false;
    const labelWidth = 10, cell = (w.contentWidth - labelWidth) / 24, rowHeight = 5.2;
    w.ensure(rowHeight * 8 + 4);
    const top = w.y;
    doc.setFont('helvetica', 'normal'); doc.setFontSize(6.5); doc.setTextColor(...MUTED);
    for (let hour = 0; hour < 24; hour += 3) doc.text(String(hour).padStart(2, '0'), w.margin + labelWidth + hour * cell + 0.5, top + 3);
    ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].forEach((day, row) => {
      const rowTop = top + 4.5 + row * rowHeight;
      doc.setTextColor(...MUTED); doc.text(day, w.margin, rowTop + 3.6);
      for (let hour = 0; hour < 24; hour++) {
        doc.setFillColor(...shade(parseFloat(cells[row * 24 + hour].style.opacity || '0')));
        doc.rect(w.margin + labelWidth + hour * cell + 0.2, rowTop + 0.2, cell - 0.4, rowHeight - 0.4, 'F');
      }
    });
    w.y = top + 4.5 + 7 * rowHeight + 3;
    return true;
  }

  function drawCalendar(doc, w, element) {
    const items = Array.from(element.children);
    if (!items.length) return false;
    const size = Math.min(4.2, w.contentWidth / 7 / 4), gap = 0.6, perRow = Math.floor(w.contentWidth / (size + gap));
    const rows = Math.ceil(items.length / perRow);
    w.ensure(rows * (size + gap) + 4);
    const top = w.y;
    items.forEach((item, index) => {
      if (!item.classList.contains('aw-calendar-cell')) return;
      const col = index % perRow, row = Math.floor(index / perRow);
      doc.setFillColor(...shade(parseFloat(item.style.opacity || '0')));
      doc.rect(w.margin + col * (size + gap), top + row * (size + gap), size, size, 'F');
    });
    w.y = top + rows * (size + gap) + 3;
    return true;
  }

  // Descriptive / predictive / prescriptive cards: keep their structure as headings, lines and bullets.
  function writeInsightCard(doc, w, card) {
    w.heading(oneLine(card.querySelector('h2')), 2);
    const body = card.querySelector('.aw-ai-card-body');
    if (!body) return;
    Array.from(body.children).forEach(element => {
      const cls = element.classList;
      if (element.tagName === 'DETAILS') {
        w.text(oneLine(element.querySelector('summary')), { size: 9, bold: true, color: MUTED, gap: 0.6 });
        element.querySelectorAll('p').forEach(p => w.text(oneLine(p), { size: 8.2, color: MUTED, gap: 0.8 }));
        return;
      }
      if (cls.contains('aw-ai-actions-title')) { w.space(1); w.text(oneLine(element), { size: 9.8, bold: true, gap: 1 }); return; }
      if (cls.contains('aw-ai-card-kicker')) { w.text(oneLine(element), { size: 9, bold: true, color: MUTED }); return; }
      if (cls.contains('aw-ai-badge')) { w.text(oneLine(element), { size: 8, color: GREEN }); return; }
      if (cls.contains('aw-forecast-legend')) return;
      if (cls.contains('aw-forecast-chart')) {
        element.querySelectorAll('.aw-forecast-month').forEach(month => w.bullet(month.getAttribute('title') || oneLine(month), { size: 8.8 }));
        return;
      }
      if (cls.contains('aw-descriptive-stats') || cls.contains('aw-forecast-pair')) {
        Array.from(element.children).forEach(stat => {
          const value = oneLine(stat.querySelector('strong'));
          const label = oneLine(stat.querySelector('span'));
          const extra = oneLine(stat.querySelector('small'));
          w.bullet(`${label}: ${value}${extra ? ` (${extra})` : ''}`, { size: 9 });
        });
        w.space(1);
        return;
      }
      if (element.tagName === 'UL' || element.tagName === 'OL') {
        Array.from(element.children).forEach((item, index) => {
          if (element.tagName === 'OL') {
            const action = oneLine(item.querySelector('strong'));
            const evidence = oneLine(item.querySelector('span'));
            w.text(`${index + 1}. ${action || oneLine(item)}`, { size: 9.2, bold: true, gap: 0.4 });
            if (evidence) w.text(evidence, { size: 8.5, color: MUTED, indent: 4.5, gap: 1.2 });
          } else {
            const parts = Array.from(item.children).filter(child => child.getAttribute('aria-hidden') !== 'true').map(child => oneLine(child)).filter(Boolean);
            w.bullet(parts.length ? parts.join(' - ') : oneLine(item), { size: 9 });
          }
        });
        w.space(1);
        return;
      }
      w.text(oneLine(element), { size: cls.contains('aw-forecast-note') ? 8.2 : 9.2, color: cls.contains('aw-forecast-note') ? MUTED : TEXT });
    });
  }

  function writeMetricCard(doc, w, card, allData) {
    const title = oneLine(card.querySelector('h3'));
    const canvas = card.querySelector('canvas[data-aw-chart]');
    const empty = card.querySelector('.aw-card-empty');
    if (canvas) {
      const kind = canvas.dataset.awChart;
      const round = kind === 'donut' || kind === 'gauge';
      const labelCount = ((allData[canvas.dataset.awKey] || {}).labels || []).length;
      const tall = (kind === 'rank' || kind === 'rank-low') && labelCount > 8;
      const pxWidth = 1000, pxHeight = round ? 380 : (tall ? 560 : 420);
      const image = chartImage(canvas, pxWidth, pxHeight);
      const mmWidth = round ? w.contentWidth * 0.72 : w.contentWidth;
      const mmHeight = mmWidth * pxHeight / pxWidth;
      w.ensure((image ? mmHeight : 0) + 10);   // keep the title on the same page as its chart
      w.heading(title, 3);
      if (image) {
        doc.addImage(image, 'JPEG', w.margin + (w.contentWidth - mmWidth) / 2, w.y, mmWidth, mmHeight);
        w.y += mmHeight + 2;
      }
    } else if (card.querySelector('.aw-heatmap')) {
      w.ensure(56);
      w.heading(title, 3);
      drawHeatmap(doc, w, card.querySelector('.aw-heatmap'));
    } else {
      w.ensure(22);
      w.heading(title, 3);
    }
    if (canvas || card.querySelector('.aw-heatmap')) {
      // drawn above
    } else if (card.querySelector('.aw-calendar')) {
      drawCalendar(doc, w, card.querySelector('.aw-calendar'));
    } else if (card.querySelector('.aw-stat-tiles')) {
      card.querySelectorAll('.aw-stat-tile').forEach(tile => w.bullet(`${oneLine(tile.querySelector('span'))}: ${oneLine(tile.querySelector('strong'))}`, { size: 9 }));
    } else if (card.querySelector('.aw-word-cloud')) {
      const words = Array.from(card.querySelectorAll('.aw-word-cloud span')).map(span => `${oneLine(span)} (${(span.getAttribute('title') || '').trim()})`);
      w.text(words.join(', '), { size: 9 });
    } else if (card.querySelector('.aw-leaflet-map')) {
      const points = (allData[card.querySelector('.aw-leaflet-map').dataset.awMap] || []).slice().sort((a, b) => b.views - a.views).slice(0, 10);
      if (points.length) w.text('Most viewed places on the map:', { size: 9, color: MUTED, gap: 0.6 });
      points.forEach(point => w.bullet(`${point.name}: ${Number(point.views).toLocaleString()} views`, { size: 9 }));
    } else if (empty) {
      w.text(`${oneLine(empty.querySelector('strong'))}. ${oneLine(empty.querySelector('span'))}`, { size: 9, color: MUTED });
    }
    const note = card.querySelector('.aw-kpi-note');
    if (note && !empty) w.text(oneLine(note), { size: 8.2, color: MUTED });
    card.querySelectorAll('.aw-card-insight').forEach(insight => {
      w.text(`${oneLine(insight.querySelector('strong'))}: ${oneLine(insight.querySelector('p'))}`, { size: 8.6, gap: 1 });
    });
    w.rule();
  }

  async function buildReport(button) {
    const JsPdf = await loadJsPdf();
    const doc = new JsPdf({ unit: 'mm', format: 'a4', orientation: 'portrait', compress: true });
    const w = createWriter(doc);
    let allData = {};
    try { allData = JSON.parse(document.getElementById('aw-chart-data')?.textContent || '{}'); } catch (error) { allData = {}; }
    const period = oneLine(document.querySelector('.aw-date-current')) || 'Selected range';
    const range = oneLine(document.querySelector('.aw-section.is-active .aw-range') || document.querySelector('.aw-range'));
    const generated = new Date().toLocaleString('en-PH', { dateStyle: 'long', timeStyle: 'short' });

    // Title block
    doc.setFillColor(...GREEN);
    doc.rect(0, 0, w.page.width, 30, 'F');
    doc.setTextColor(255, 255, 255);
    doc.setFont('helvetica', 'bold'); doc.setFontSize(17);
    doc.text('KulToura Tourism Analytics Report', w.margin, 13);
    doc.setFont('helvetica', 'normal'); doc.setFontSize(9.5);
    doc.text(clean(`Malvar, Batangas  |  Period: ${period}${range ? ` ${range}` : ''}  |  Generated ${generated}`), w.margin, 21);
    w.y = 38;

    // Headline KPIs, two per row
    const kpis = Array.from(document.querySelectorAll('.aw-kpi-card'));
    if (kpis.length) {
      w.heading('Key figures', 1);
      const boxWidth = (w.contentWidth - 4) / 2, boxHeight = 22;
      kpis.forEach((kpi, index) => {
        if (index % 2 === 0) w.ensure(boxHeight + 3);
        const x = w.margin + (index % 2) * (boxWidth + 4);
        const top = w.y;
        doc.setDrawColor(...LINE); doc.setFillColor(247, 249, 245); doc.setLineWidth(0.3);
        doc.roundedRect(x, top, boxWidth, boxHeight, 2, 2, 'FD');
        doc.setFont('helvetica', 'normal'); doc.setFontSize(8); doc.setTextColor(...MUTED);
        doc.text(doc.splitTextToSize(clean(oneLine(kpi.querySelector('h2'))), boxWidth - 6)[0] || '', x + 3, top + 5);
        doc.setFont('helvetica', 'bold'); doc.setFontSize(13); doc.setTextColor(...GREEN);
        doc.text(doc.splitTextToSize(clean(oneLine(kpi.querySelector('strong'))), boxWidth - 6)[0] || '', x + 3, top + 12);
        doc.setFont('helvetica', 'normal'); doc.setFontSize(7.5); doc.setTextColor(...TEXT);
        doc.text(doc.splitTextToSize(clean(oneLine(kpi.querySelector('p'))), boxWidth - 6).slice(0, 2), x + 3, top + 16.5);
        if (index % 2 === 1 || index === kpis.length - 1) w.y = top + boxHeight + 3;
      });
    }

    // Descriptive / predictive / prescriptive
    const insightCards = Array.from(document.querySelectorAll('.aw-ai-dashboard .aw-ai-card'));
    if (insightCards.length) {
      w.heading('Descriptive, predictive and prescriptive analytics', 1);
      insightCards.forEach(card => { writeInsightCard(doc, w, card); w.space(2); });
    }

    // Every tab's charts (the Community tab is the review list, not charts)
    const sections = Array.from(document.querySelectorAll('.analytics-workspace .aw-section'));
    for (const [index, section] of sections.entries()) {
      const cards = Array.from(section.querySelectorAll('.aw-grid > .aw-card'));
      if (!cards.length) continue;
      if (button) button.querySelector('span').textContent = `PDF ${Math.round((index / sections.length) * 100)}%`;
      await new Promise(resolve => setTimeout(resolve, 0));   // keep the page responsive while drawing
      doc.addPage();
      w.y = w.margin;
      w.heading(oneLine(section.querySelector('.aw-section-head h2')), 1);
      const subtitle = oneLine(section.querySelector('.aw-section-head p'));
      if (subtitle) w.text(subtitle, { size: 8.5, color: MUTED, gap: 3 });
      cards.forEach(card => writeMetricCard(doc, w, card, allData));
    }

    // Page numbers and footer
    const pages = doc.getNumberOfPages();
    for (let number = 1; number <= pages; number++) {
      doc.setPage(number);
      doc.setFont('helvetica', 'normal'); doc.setFontSize(7.5); doc.setTextColor(...MUTED);
      doc.text(clean(`KulToura analytics  |  ${period}${range ? ` ${range}` : ''}`), w.margin, w.page.height - 7);
      doc.text(`Page ${number} of ${pages}`, w.page.width - w.margin, w.page.height - 7, { align: 'right' });
    }
    const stamp = new Date();
    const pad = value => String(value).padStart(2, '0');
    doc.save(`kultoura-analytics-${stamp.getFullYear()}-${pad(stamp.getMonth() + 1)}-${pad(stamp.getDate())}.pdf`);
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('[data-aw-pdf]');
    if (!button || button.disabled) return;
    event.preventDefault();
    const label = button.querySelector('span');
    const original = label ? label.textContent : '';
    button.disabled = true;
    if (label) label.textContent = 'Preparing...';
    buildReport(button)
      .catch(error => { console.error(error); window.alert(error.message || 'The PDF report could not be created.'); })
      .finally(() => { button.disabled = false; if (label) label.textContent = original; });
  });
})();
