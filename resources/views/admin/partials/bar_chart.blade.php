{{--
  One-series bar chart (sprint note 28). $id, $data = [['label' => …, 'value' => …], …], $unit = count|money, $name = what the bars are.
  Thin rounded bars on one axis, recessive grid, a hover tooltip per bar; the page shows the numbers as a table too.
--}}
<div class="viz-root position-relative">
  <div class="fin-chart" style="min-height:{{ $height ?? 240 }}px" id="{{ $id }}" role="img" aria-label="{{ $name }} — bar chart; the figures are also listed in the table"></div>
  <div class="fin-tip" id="{{ $id }}-tip" hidden></div>
</div>
<script>
window.dtBarChart = window.dtBarChart || function (el, tip, data, unit, name, height) {
  if (!el) return;
  var fmt = function (v) { return unit === 'money' ? 'CA$' + Math.round(v).toLocaleString('en-CA') : Math.round(v).toLocaleString('en-CA'); };
  function draw() {
    var W = el.clientWidth || 600, H = height || 240, padL = unit === 'money' ? 64 : 40, padB = 28, padT = 8, padR = 8;
    var max = Math.max(1, Math.max.apply(null, data.map(function (d) { return d.value; })));
    // Four gridlines on round values (1, 2, 2.5, 5 × 10ⁿ); counts never get fractional ticks.
    var raw = max / 4, mag = Math.pow(10, Math.floor(Math.log10(raw))), tick = [1, 2, 2.5, 5, 10].map(function (m) { return m * mag; }).find(function (t) { return t >= raw; });
    if (unit !== 'money') tick = Math.max(1, Math.ceil(tick));
    var nice = tick * 4;
    var plotW = W - padL - padR, plotH = H - padT - padB, group = plotW / Math.max(1, data.length);
    var bar = Math.max(3, Math.min(32, group - 4)), y = function (v) { return padT + plotH - Math.max(0, v) / nice * plotH; };
    var svg = '<svg width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" xmlns="http://www.w3.org/2000/svg">';
    for (var i = 0; i <= 4; i++) {
      var v = nice / 4 * i, gy = y(v);
      svg += '<line x1="' + padL + '" x2="' + (W - padR) + '" y1="' + gy + '" y2="' + gy + '" stroke="var(--grid)" stroke-width="1"/>';
      svg += '<text x="' + (padL - 8) + '" y="' + (gy + 4) + '" text-anchor="end" font-size="11" fill="var(--text-secondary)">' + fmt(v) + '</text>';
    }
    var every = Math.ceil(data.length / Math.max(2, Math.floor(plotW / 70)));
    data.forEach(function (d, i) {
      var x = padL + group * i + (group - bar) / 2, top = y(d.value), h = padT + plotH - top, r = Math.min(4, bar / 2, h);
      if (h > 0) svg += '<path d="M' + x + ',' + (padT + plotH) + 'V' + (top + r) + 'Q' + x + ',' + top + ' ' + (x + r) + ',' + top + 'H' + (x + bar - r) + 'Q' + (x + bar) + ',' + top + ' ' + (x + bar) + ',' + (top + r) + 'V' + (padT + plotH) + 'Z" fill="var(--series-1)"/>';
      if (i % every === 0) svg += '<text x="' + (padL + group * i + group / 2) + '" y="' + (H - 8) + '" text-anchor="middle" font-size="11" fill="var(--text-secondary)">' + d.label.replace('Week of ', '') + '</text>';
      svg += '<rect x="' + (padL + group * i) + '" y="' + padT + '" width="' + group + '" height="' + plotH + '" fill="transparent" data-i="' + i + '"/>';
    });
    svg += '<line x1="' + padL + '" x2="' + (W - padR) + '" y1="' + (padT + plotH) + '" y2="' + (padT + plotH) + '" stroke="var(--axis)" stroke-width="1"/></svg>';
    el.innerHTML = svg;
  }
  el.addEventListener('mousemove', function (e) {
    var r = e.target.closest('rect[data-i]'); if (!r) { tip.hidden = true; return; }
    var d = data[+r.dataset.i];
    tip.innerHTML = '<b>' + d.label + '</b><span><i style="background:var(--series-1)"></i>' + name + ': ' + fmt(d.value) + '</span>';
    var box = el.getBoundingClientRect(); tip.hidden = false;
    tip.style.left = Math.min(box.width - 200, Math.max(0, e.clientX - box.left + 12)) + 'px'; tip.style.top = (e.clientY - box.top + 12) + 'px';
  });
  el.addEventListener('mouseleave', function () { tip.hidden = true; });
  draw(); window.addEventListener('resize', draw);
};
dtBarChart(document.getElementById(@json($id)), document.getElementById(@json($id.'-tip')), @json(array_values($data)), @json($unit), @json($name), @json($height ?? 240));
</script>
