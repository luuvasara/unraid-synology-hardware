// charts_test.cjs <plugin dir> - what the History tab and the page's 5 s poll ask the server for, and which reply ends up
// on the page, without a browser (build host only). Written: 2026-12-11.
// js/synohw-charts.js and js/synohw-page.js run in a node vm context against small stand-ins: jQuery's requests are
// recorded and answered by hand, uPlot only keeps the lines and the columns it is given, and the test moves the clock and
// the timers. Nothing is drawn.
'use strict';
const fs = require('fs'), vm = require('vm'), path = require('path');
const P = process.argv[2];
if (!P) { console.error('usage: node charts_test.cjs <plugin dir>'); process.exit(2); }
let passes = 0, fails = 0;
function check(name, fn) {
  let r;
  try { r = fn(); } catch (e) { r = 'the test raised: ' + String(e && e.stack ? e.stack : e).split('\n').slice(0, 3).join(' | '); }
  if (r === true) { passes++; console.log('PASS ' + name); } else { fails++; console.log('FAIL ' + name + '  [' + (typeof r === 'string' ? r : JSON.stringify(r)) + ']'); }
}

const NOW = 1800000000;   // the server's clock in the replies, s

/* one page: both scripts loaded and started, as after "document ready" */
function page(opt) {
  opt = opt || {};
  const T = { now: NOW * 1000, reqs: [], timers: [], charts: [], handlers: {}, ready: [], els: {}, nextTimer: 1, live: '' };
  function elem(id) {
    return { id: id, hidden: false, className: '', textContent: '', innerHTML: '', offsetParent: {}, clientWidth: 800, style: {}, attrs: {},
             setAttribute: function (k, v) { this.attrs[k] = String(v); }, getAttribute: function (k) { return k in this.attrs ? this.attrs[k] : null; },
             addEventListener: function () {}, querySelector: function () { return null; }, appendChild: function () {} };
  }
  ['synohw-boot', 'synohw-graphs', 'synohw-graphs-msg', 'synohw-graphs-plots', 'synohw-chart-temp', 'synohw-chart-duty', 'synohw-chart-dxtemp',
   'synohw-chart-dxtemp-h', 'synohw-chart-dxtemp-msg', 'synohw-legend-ds', 'synohw-legend-dx'].forEach(function (id) { T.els[id] = elem(id); });
  T.els['synohw-boot'].attrs['data-time'] = '12:00:00';
  const block = elem('a-live-block'); block.attrs['data-synohw-block'] = 'temps';

  /* jQuery: requests are kept in T.reqs until the test answers them; everything else is a chain that does nothing */
  function request(url, data, o) {
    const d = { cbs: { done: [], fail: [], always: [] } };
    ['done', 'fail', 'always'].forEach(function (k) { d[k] = function (f) { d.cbs[k].push(f); return d; }; });
    T.reqs.push({ url: url, data: Object.assign({}, data), opts: o || {}, d: d, state: 'open' });
    return d;
  }
  function settle(req, how, args) {
    if (req.state !== 'open') throw new Error('request answered twice');
    req.state = how;
    req.d.cbs[how].concat(req.d.cbs.always).forEach(function (f) { f.apply(null, args); });
  }
  function chain(sel) {
    const c = {
      length: 0, t: '',
      on: function (ev, a, b) {
        const key = (typeof sel === 'string' ? sel : 'document') + (typeof a === 'string' ? ' ' + a : '') + '@' + ev;
        (T.handlers[key] = T.handlers[key] || []).push(typeof a === 'function' ? a : b); return c;
      },
      each: function (f) { if (sel === '[data-synohw-block]') f.call(block, 0, block); return c; },
      text: function (v) { if (v === undefined) return c.t; c.t = String(v); if (sel === '.synohw-live-state') T.live = c.t; return c; },
      html: function (v) { if (v === undefined) return c.t; c.t = String(v); return c; },
      attr: function () { return c; }, prop: function () { return c; }, first: function () { return c; }, trigger: function () { return c; },
      find: function () { return chain(null); }, filter: function () { return chain(null); }, data: function () { return undefined; }
    };
    return c;
  }
  function $(a) { if (typeof a === 'function') { T.ready.push(a); return undefined; } return chain(a); }
  $.post = function (url, data) { return request(url, data, {}); };
  $.ajax = function (o) { return request(o.url, o.data, o); };
  $.each = function (o, f) { Object.keys(o).forEach(function (k) { f(k, o[k]); }); };

  /* uPlot: keeps its lines and the columns it is given, and notes when the two do not fit */
  function UPlot(opts, data, target) {
    this.series = opts.series; this.id = target && target.id; this.alive = true; this.bad = []; this.cursor = { idx: null };
    T.charts.push(this); this.take(data, 'built');
  }
  UPlot.prototype.take = function (data, what) {
    this.data = data;
    if (data.length !== this.series.length) this.bad.push(this.id + ' ' + what + ': ' + data.length + ' columns for ' + this.series.length + ' lines');
  };
  UPlot.prototype.setData = function (data) { this.take(data, 'new data'); };
  UPlot.prototype.destroy = function () { this.alive = false; };
  ['setSeries', 'redraw', 'setSize', 'setCursor'].forEach(function (m) { UPlot.prototype[m] = function () {}; });
  UPlot.paths = { stepped: function () { return function () {}; } };

  const doc = { hidden: false, activeElement: null, body: {}, documentElement: elem('html'), getElementById: function (id) { return T.els[id] || null; } };
  const win = {
    jQuery: $, uPlot: UPlot, devicePixelRatio: 1, scrollTo: function () {},
    getComputedStyle: function () { return { backgroundColor: 'rgb(20, 20, 20)', getPropertyValue: function () { return '#888'; } }; },
    localStorage: { getItem: function () { return opt.range ? String(opt.range) : null; }, setItem: function () {} }
  };
  const box = {
    window: win, document: doc, console: console, clock: T,
    setTimeout: function (fn, ms) { const id = T.nextTimer++; T.timers.push({ id: id, fn: fn, ms: ms }); return id; },
    clearTimeout: function (id) { T.timers = T.timers.filter(function (t) { return t.id !== id; }); },
    setInterval: function () { return 0; }
  };
  vm.createContext(box);
  vm.runInContext('Date.now = function () { return clock.now; };', box);
  ['synohw-charts.js', 'synohw-page.js'].forEach(function (f) { vm.runInContext(fs.readFileSync(path.join(P, 'js', f), 'utf8'), box, { filename: f }); });
  T.ready.forEach(function (f) { f(); });

  T.loads = function () { return T.reqs.filter(function (r) { return r.data.action === 'history'; }); };   // requests for a whole range
  T.polls = function () { return T.reqs.filter(function (r) { return r.data.action === undefined; }); };    // the 5 s poll
  T.answer = function (req, reply) { settle(req, 'done', [reply, 'success', {}]); };
  T.fails = function (req, status, why) { settle(req, 'fail', [{ status: status }, why || 'error', '']); };
  T.tick = function () { const due = T.timers; T.timers = []; due.forEach(function (t) { t.fn(); }); };       // every timer set so far runs once
  T.later = function (s) { T.now += s * 1000; };
  T.range = function (v) { T.handlers['input[name=synohw-range]@change'].forEach(function (f) { f.call({ value: String(v) }); }); };   // the 1 h / 6 h / 24 h buttons
  T.params = function () { return win.SynoHWCharts.pollParams(); };
  T.chart = function (id) { const c = T.charts.filter(function (u) { return u.alive && u.id === id; }); return c.length === 1 ? c[0] : null; };
  T.x = function () { const c = T.chart('synohw-chart-temp'); return c ? c.data[0].map(function (t) { return t - NOW; }) : null; };   // the main graph's time column, s from NOW
  T.misfits = function () { return T.charts.reduce(function (a, u) { return a.concat(u.bad); }, []); };
  T.msg = function () { return T.els['synohw-graphs-msg'].textContent; };
  return T;
}

/* replies. hist(): the samples at the times ts (s from NOW) for the given disk keys; since = the "samples after" the reply answers */
function hist(range, since, ts, keys, now) {
  const n = ts.length, rep = function (c) { return new Array(n + 1).join(c); }, all = function (v) { return ts.map(function () { return v; }); };
  const h = { exists: true, range: range, since: since ? NOW + since : 0, now: now === undefined ? NOW : NOW + now, t: ts.map(function (t) { return NOW + t; }),
              cpu: all(40), duty: all(20), want: all(20), sweep: all(0), dxal: all(null), mode: rep('L'), why: rep('d'), dsm: rep('-'), dx: rep('-'), dxw: rep('-'), dxy: rep('-'),
              disks: {}, dst: {}, cores: {} };
  keys.forEach(function (k) { h.disks[k] = all(30); h.dst[k] = rep('n'); });
  return h;
}
function meta(boxes) {   // { history key: 'ds' | 'dx' }
  const m = { disks: {}, cores: {}, mode: 'LOW', tables: {}, first: NOW - 80000, period: 30, box_names: { ds: 'DS2415+', dx: 'DX1215' }, dx_table: null };
  Object.keys(boxes).forEach(function (k, i) { m.disks[k] = { box: boxes[k], device: 'sd' + 'bcdefgh'.charAt(i), model: 'MODEL' + i, serial: '', via: '' }; });
  return m;
}
const DS = { parity: 'ds', disk1: 'ds' };
function whole(range, ts, boxes) { boxes = boxes || DS; return { ok: true, time: '12:00:00', hist: hist(range, 0, ts, Object.keys(boxes)), meta: meta(boxes) }; }
function more(range, since, ts, boxes, now) { boxes = boxes || DS; return { ok: true, time: '12:00:05', html: {}, hist: hist(range, since, ts, Object.keys(boxes), now), meta: meta(boxes) }; }
function same(a, b) { return JSON.stringify(a) === JSON.stringify(b); }

/* ---- which reply counts ---- */
check('history: of two requests the newer one counts, also when the older one answers last (1 h asked, then 6 h: the 6 h samples stay and the poll goes on from them)', function () {
  const T = page(); T.answer(T.loads()[0], whole(86400, [-100, -50]));
  T.range(3600); T.range(21600);
  const a = T.loads()[1], b = T.loads()[2];
  T.answer(b, whole(21600, [-20000, -100, -50])); T.answer(a, whole(3600, [-90, -40]));
  const x = T.x(), p = T.params();
  return (x && x[0] === -20000 && x[x.length - 1] === -50 && p.range === 21600 && p.since === NOW - 50) || { graph: x, poll: p };
});
check('history: an older request that ends first does not end the wait for the newer one (no poll asks for samples meanwhile), and its failure is not shown (24 h on the page, 1 h asked, then 24 h again)', function () {
  const T = page(); T.answer(T.loads()[0], whole(86400, [-100, -50]));
  T.range(3600); T.range(86400);
  const a = T.loads()[1], b = T.loads()[2];
  T.fails(a, 502);
  const p1 = T.params(), m1 = T.msg();
  T.answer(b, whole(86400, [-20000, -100, -50]));
  const x = T.x(), p2 = T.params();
  return (p1.range === undefined && !/failed/.test(m1) && x && x[0] === -20000 && p2.range === 86400 && p2.since === NOW - 50 && T.loads().length === 3)
    || { pollWhileWaiting: p1, message: m1, graph: x, pollAfterwards: p2, requests: T.loads().length };
});
check('history: a poll reply that answers an older question is not added to a history loaded after it (no sample twice)', function () {
  const T = page(); T.answer(T.loads()[0], whole(86400, [-100, -50]));
  T.tick(); const poll = T.polls()[0];                      // asks for the samples after -50
  T.range(3600); T.range(86400);
  T.answer(T.loads()[2], whole(86400, [-100, -50, -20]));   // the newer load already holds the sample of -20
  T.answer(poll, more(86400, -50, [-20]));
  const x = T.x();
  return (poll.data.since === NOW - 50 && same(x, [-100, -50, -20])) || { asked: poll.data, graph: x };
});

/* ---- a range change that fails ---- */
check('history: a range change that fails is asked again after 30 s; until it arrives no poll asks for "samples after" in a range that was never loaded', function () {
  const T = page({ range: 3600 }); T.answer(T.loads()[0], whole(3600, [-100, -50]));
  T.range(86400); T.fails(T.loads()[1], 502);
  const p1 = T.params(), m = T.msg();
  T.later(29); T.params(); const early = T.loads().length;
  T.later(2); const p2 = T.params(), again = T.loads()[2];
  if (!again) return { pollAfterTheFailure: p1, message: m, rangesAsked: T.loads().map(function (r) { return r.data.range; }) };
  T.answer(again, whole(86400, [-80000, -100, -50]));
  const x = T.x(), p3 = T.params();
  return (p1.range === undefined && /retrying every 30 s/.test(m) && early === 2 && again.data.range === 86400 && p2.range === undefined && x && x[0] === -80000 && p3.range === 86400 && p3.since === NOW - 50)
    || { pollAfterTheFailure: p1, message: m, requestsBefore30s: early, asked: again.data, graph: x, pollAfterwards: p3 };
});
check('history: a first load that fails is asked again after 30 s', function () {
  const T = page(); T.fails(T.loads()[0], 500);
  T.later(29); T.params(); const early = T.loads().length;
  T.later(2); T.params();
  return (early === 1 && T.loads().length === 2 && T.loads()[1].data.range === 86400) || { requestsBefore30s: early, requests: T.loads().length };
});

/* ---- a reply that never comes ---- */
check('live poll: the request has a time limit, and when it runs out the page says so and the next poll is set (a reply that never comes cannot stop the updates)', function () {
  const T = page(); T.answer(T.loads()[0], whole(86400, [-100, -50]));
  T.tick(); const poll = T.polls()[0], limit = poll.opts.timeout;
  if (!(limit >= 5000 && limit <= 60000)) return 'the poll is sent without a time limit: ' + JSON.stringify(poll.opts);
  T.fails(poll, 0, 'timeout'); const said = T.live; T.tick();
  return (/timeout/.test(said) && T.polls().length === 2 && String(poll.opts.type || poll.opts.method).toUpperCase() === 'POST' && poll.data.blocks === 'temps')
    || { said: said, polls: T.polls().length, sentAs: poll.opts.type, data: poll.data };
});
check('history: the request for a range has a time limit too (the polls wait for it)', function () {
  const T = page(), o = T.loads()[0].opts;
  return (o.timeout >= 5000 && o.timeout <= 120000 && String(o.type || o.method).toUpperCase() === 'POST') || 'sent without a time limit: ' + JSON.stringify(o);
});

/* ---- a disk that changes unit ---- */
check('graphs: a disk that now belongs to the other unit moves to that unit\'s graph (every graph gets as many columns as it has lines)', function () {
  const T = page(); T.answer(T.loads()[0], whole(86400, [-100, -50]));
  const lines0 = T.chart('synohw-chart-temp').series.length, dx0 = T.chart('synohw-chart-dxtemp');
  T.tick(); T.answer(T.polls()[0], more(86400, -50, [-20], { parity: 'ds', disk1: 'dx' }));
  const main = T.chart('synohw-chart-temp'), dx = T.chart('synohw-chart-dxtemp'), bad = T.misfits(), labels = function (u) { return u && u.series.slice(1).map(function (s) { return s.label; }); };
  return (lines0 === 4 && dx0 === null && !bad.length && main && main.series.length === 3 && dx && dx.series.length === 2 && /^disk1/.test(dx.series[1].label) && same(T.x(), [-100, -50, -20]) && T.loads().length === 1)
    || { misfits: bad, mainUnitLines: labels(main), expansionUnitLines: labels(dx), graph: T.x() };
});

/* ---- the server's clock was set back ---- */
check('history after a clock step back: when the server answers a poll with the whole range again (the page\'s last sample is ahead of its clock), the graph shows that range once and in order, and the poll goes on from its last sample', function () {
  const T = page(); T.answer(T.loads()[0], whole(86400, [-100, -50]));
  T.tick(); T.answer(T.polls()[0], more(86400, 0, [-3700, -3650, -3610], DS, -3600));
  const x = T.x(), p = T.params();
  return (same(x, [-3700, -3650, -3610]) && p.since === NOW - 3610 && T.loads().length === 1) || { graph: x, poll: p };
});

console.log('charts_test: ' + passes + ' passed, ' + fails + ' failed');
process.exit(fails ? 1 : 0);
