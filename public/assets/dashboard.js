/* Analytics Lite - dashboard JS (CSP-safe: no inline, no eval, self only).
   - Draws the daily chart on a <canvas> from JSON embedded in #chart-data.
   - Copy-snippet buttons.
   - "Test tracker" buttons -> GET /sites/test?id=. */
(function () {
  "use strict";

  function fmt(n) {
    return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ".");
  }

  // ---- Chart ------------------------------------------------------------
  function drawChart() {
    var canvas = document.getElementById("chart");
    var dataEl = document.getElementById("chart-data");
    if (!canvas || !dataEl || !canvas.getContext) { return; }

    var data;
    try { data = JSON.parse(dataEl.textContent || "[]"); } catch (e) { return; }
    if (!data.length) {
      var ctx0 = canvas.getContext("2d");
      ctx0.fillStyle = "#9aa0bd";
      ctx0.font = "14px sans-serif";
      ctx0.fillText("Sem dados no período.", 12, 24);
      return;
    }

    // Hi-DPI aware sizing.
    var ratio = window.devicePixelRatio || 1;
    var cssW = canvas.clientWidth || 800;
    var cssH = canvas.height || 240;
    canvas.width = cssW * ratio;
    canvas.height = cssH * ratio;
    var ctx = canvas.getContext("2d");
    ctx.scale(ratio, ratio);

    var padL = 44, padR = 12, padT = 14, padB = 26;
    var W = cssW - padL - padR;
    var H = cssH - padT - padB;

    var maxV = 1;
    data.forEach(function (d) { maxV = Math.max(maxV, d.pageviews, d.visitors); });
    // round max up to a "nice" number
    var pow = Math.pow(10, Math.floor(Math.log10(maxV)));
    maxV = Math.ceil(maxV / pow) * pow;

    var n = data.length;
    var xAt = function (i) { return padL + (n === 1 ? W / 2 : (i / (n - 1)) * W); };
    var yAt = function (v) { return padT + H - (v / maxV) * H; };

    // Grid + Y labels
    ctx.strokeStyle = "#2a2f48";
    ctx.fillStyle = "#9aa0bd";
    ctx.lineWidth = 1;
    ctx.font = "11px sans-serif";
    var steps = 4;
    for (var g = 0; g <= steps; g++) {
      var val = (maxV / steps) * g;
      var y = yAt(val);
      ctx.beginPath(); ctx.moveTo(padL, y); ctx.lineTo(padL + W, y); ctx.stroke();
      ctx.fillText(fmt(Math.round(val)), 4, y + 3);
    }

    // X labels (first, middle, last)
    function xlabel(i) {
      var d = data[i].date || "";
      return d.slice(5); // MM-DD
    }
    ctx.textAlign = "center";
    [0, Math.floor((n - 1) / 2), n - 1].forEach(function (i) {
      if (i >= 0 && i < n) { ctx.fillText(xlabel(i), xAt(i), padT + H + 18); }
    });
    ctx.textAlign = "left";

    function series(key, color, fill) {
      ctx.beginPath();
      data.forEach(function (d, i) {
        var x = xAt(i), y = yAt(d[key] || 0);
        if (i === 0) { ctx.moveTo(x, y); } else { ctx.lineTo(x, y); }
      });
      ctx.strokeStyle = color; ctx.lineWidth = 2; ctx.stroke();
      if (fill) {
        ctx.lineTo(xAt(n - 1), yAt(0)); ctx.lineTo(xAt(0), yAt(0)); ctx.closePath();
        ctx.fillStyle = fill; ctx.fill();
      }
      // points
      ctx.fillStyle = color;
      data.forEach(function (d, i) {
        ctx.beginPath(); ctx.arc(xAt(i), yAt(d[key] || 0), 2.5, 0, Math.PI * 2); ctx.fill();
      });
    }

    series("pageviews", "#6c8cff", "rgba(108,140,255,.12)");
    series("visitors", "#8f6cff", null);

    // Legend
    ctx.font = "12px sans-serif";
    ctx.fillStyle = "#6c8cff"; ctx.fillRect(padL, 2, 10, 10);
    ctx.fillStyle = "#9aa0bd"; ctx.fillText("Pageviews", padL + 15, 11);
    ctx.fillStyle = "#8f6cff"; ctx.fillRect(padL + 95, 2, 10, 10);
    ctx.fillStyle = "#9aa0bd"; ctx.fillText("Visitantes", padL + 110, 11);
  }

  // ---- Copy snippet -----------------------------------------------------
  function bindCopy() {
    document.querySelectorAll(".copy").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var text = btn.getAttribute("data-snippet") || "";
        var done = function () {
          var old = btn.textContent; btn.textContent = "Copiado!";
          setTimeout(function () { btn.textContent = old; }, 1500);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(text).then(done, function () {});
        } else {
          var ta = document.createElement("textarea");
          ta.value = text; document.body.appendChild(ta); ta.select();
          try { document.execCommand("copy"); done(); } catch (e) {}
          document.body.removeChild(ta);
        }
      });
    });
  }

  // ---- Test tracker -----------------------------------------------------
  function testTracker(id, target) {
    target.textContent = "Testando...";
    target.className = "test-result";
    fetch("/sites/test?id=" + encodeURIComponent(id), { credentials: "same-origin" })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.installed) {
          target.textContent = "Instalado · última visita " + (d.last_hit_at || "?") +
            " (" + fmt(d.recent_hits) + " hits/30d)";
          target.className = "test-result ok";
        } else {
          target.textContent = "Sem visitas recentes. Verifique o snippet.";
          target.className = "test-result no";
        }
      })
      .catch(function () {
        target.textContent = "Falha ao testar.";
        target.className = "test-result no";
      });
  }

  function bindTest() {
    // Site admin list: buttons with class .test and a sibling result span.
    document.querySelectorAll("button.test").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var id = btn.getAttribute("data-id");
        var span = document.querySelector('.test-result[data-for="' + id + '"]');
        if (span) { testTracker(id, span); }
      });
    });
    // Per-site page single button.
    var single = document.getElementById("test-tracker");
    if (single) {
      single.addEventListener("click", function () {
        var res = document.getElementById("test-result");
        if (res) { testTracker(single.getAttribute("data-id"), res); }
      });
    }
  }

  // ---- Breakdown bar widths (kept out of inline styles for strict CSP) ---
  function sizeBars() {
    document.querySelectorAll(".barfill").forEach(function (el) {
      var pct = parseInt(el.getAttribute("data-pct") || "0", 10);
      if (isNaN(pct)) { pct = 0; }
      el.style.width = Math.max(0, Math.min(100, pct)) + "%";
    });
  }

  // ---- Live visitors panel ---------------------------------------------
  function initRealtime() {
    var panel = document.getElementById("live-panel");
    if (!panel) { return; }

    var scope = panel.getAttribute("data-scope") || "global";
    var id = panel.getAttribute("data-id") || "";
    var poll = parseInt(panel.getAttribute("data-poll") || "15", 10);
    if (isNaN(poll) || poll < 5) { poll = 15; }

    var url = "/realtime" + (scope === "site" && id ? "?id=" + encodeURIComponent(id) : "");
    var elVisitors = document.getElementById("live-visitors");
    var elPageviews = document.getElementById("live-pageviews");
    var listEl = document.getElementById(scope === "site" ? "live-pages" : "live-sites");
    var timer = null;

    function setEmpty(msg) {
      if (!listEl) { return; }
      listEl.textContent = "";
      var li = document.createElement("li");
      li.className = "empty";
      li.textContent = msg;
      listEl.appendChild(li);
    }

    function renderList(data) {
      if (!listEl) { return; }
      var rows = scope === "site" ? (data.pages || []) : (data.sites || []);
      if (!rows.length) {
        setEmpty("Ninguém navegando agora.");
        return;
      }
      listEl.textContent = "";
      rows.forEach(function (r) {
        var li = document.createElement("li");
        var label;
        if (scope === "site") {
          label = document.createElement("span");
          label.className = "live-label";
          label.textContent = r.path || "/";
        } else {
          label = document.createElement("a");
          label.className = "live-label";
          label.href = "/site?id=" + encodeURIComponent(r.id);
          label.textContent = r.name || ("#" + r.id);
        }
        var val = document.createElement("span");
        val.className = "live-count";
        val.textContent = fmt(scope === "site" ? (r.pageviews || 0) : (r.active_visitors || 0));
        li.appendChild(label);
        li.appendChild(val);
        listEl.appendChild(li);
      });
    }

    function apply(data) {
      if (elVisitors) { elVisitors.textContent = fmt(data.active_visitors || 0); }
      if (elPageviews) { elPageviews.textContent = fmt(data.pageviews || 0); }
      panel.classList.toggle("has-visitors", (data.active_visitors || 0) > 0);
      renderList(data);
    }

    function tick() {
      fetch(url, { credentials: "same-origin", headers: { Accept: "application/json" } })
        .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
        .then(apply)
        .catch(function () { setEmpty("Falha ao atualizar."); });
    }

    tick();
    timer = setInterval(tick, poll * 1000);

    // Pause polling while the tab is hidden; refresh immediately on return.
    document.addEventListener("visibilitychange", function () {
      if (document.hidden) {
        if (timer) { clearInterval(timer); timer = null; }
      } else if (!timer) {
        tick();
        timer = setInterval(tick, poll * 1000);
      }
    });
  }

  function init() {
    drawChart();
    sizeBars();
    bindCopy();
    bindTest();
    initRealtime();
  }
  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
  var rt;
  window.addEventListener("resize", function () {
    clearTimeout(rt); rt = setTimeout(drawChart, 200);
  });
})();
