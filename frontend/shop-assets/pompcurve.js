// Read-out on the line of the chosen pump (Melding: TAK-0637): hover with a mouse, tap or slide with a finger. Near a measured
// point it shows that point, in between it reads the straight line. Without script the table below the chart has the points.
(function () {
  'use strict';

  var SNAP = 9;
  var box = document.querySelector('.pump-curve');
  if (!box) return;
  var tip = box.querySelector('.pump-curve-tip');

  function text(value, minimum) {
    return value.toLocaleString('nl-NL', { minimumFractionDigits: minimum, maximumFractionDigits: 3, useGrouping: false });
  }

  function hide() {
    tip.hidden = true;
    box.querySelectorAll('.pump-curve-guide, .pump-curve-mark').forEach(function (part) { part.setAttribute('hidden', ''); });
  }

  // The place on the line at a horizontal position of the drawing: [flow, head, x, y].
  function read(points, x) {
    var near = points.reduce(function (best, point) { return Math.abs(point[2] - x) < Math.abs(best[2] - x) ? point : best; });
    var last = points[points.length - 1];
    if (Math.abs(near[2] - x) <= SNAP || x <= points[0][2] || x >= last[2]) return near;
    var next = points.findIndex(function (point) { return point[2] > x; });
    var from = points[next - 1];
    var to = points[next];
    var part = (x - from[2]) / (to[2] - from[2]);
    var between = [0, 1, 2, 3].map(function (index) { return from[index] + part * (to[index] - from[index]); });
    return [Math.round(between[0] * 10) / 10, Math.round(between[1]), between[2], between[3]];
  }

  function show(svg, event) {
    var area = svg.getBoundingClientRect();
    var scale = area.width / svg.viewBox.baseVal.width;
    var place = read(JSON.parse(svg.dataset.points), (event.clientX - area.left) / scale);
    var guide = svg.querySelector('.pump-curve-guide');
    var mark = svg.querySelector('.pump-curve-mark');
    guide.setAttribute('x1', place[2]);
    guide.setAttribute('x2', place[2]);
    mark.setAttribute('cx', place[2]);
    mark.setAttribute('cy', place[3]);
    guide.removeAttribute('hidden');
    mark.removeAttribute('hidden');
    tip.textContent = text(place[0], 1) + ' m³/uur → ' + text(place[1], 0) + ' m, ongeveer ' + text(Math.round(place[1]) / 10, 1) + ' bar aan de pomp';
    tip.hidden = false;
    // Above and right of the point, where the falling line is not, and always within the chart.
    var left = place[2] * scale + 10;
    tip.style.left = Math.max(0, Math.min(box.clientWidth - tip.offsetWidth, left)) + 'px';
    tip.style.top = Math.max(0, place[3] * scale - tip.offsetHeight - 14) + 'px';
  }

  box.querySelectorAll('svg').forEach(function (svg) {
    svg.addEventListener('pointerdown', function (event) { show(svg, event); });
    svg.addEventListener('pointermove', function (event) { show(svg, event); });
    svg.addEventListener('pointerleave', function (event) { if (event.pointerType === 'mouse') hide(); });
  });
  document.addEventListener('pointerdown', function (event) { if (!box.contains(event.target)) hide(); });
  window.addEventListener('resize', hide);
})();
