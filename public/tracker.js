/*!
 * Analytics Lite - tracker (privacy-first, no cookies / no localStorage).
 *
 * Usage:
 *   <script defer src="https://analytics.example.com/tracker.js"
 *           data-site="marketing-site"></script>
 *
 * Custom events:
 *   AnalyticsLite.trackEvent('cta_click', { label: 'signup', value: 'hero' });
 *
 * It sets no cookies, writes no storage, and creates no persistent identifier.
 * Approximate visitor/session identity is derived SERVER-SIDE from a daily,
 * rotating hash - nothing identifying is kept in the browser.
 */
(function () {
  "use strict";

  try {
    var script = document.currentScript;
    if (!script) {
      // Fallback: last script tag that points at tracker.js
      var all = document.getElementsByTagName("script");
      for (var i = all.length - 1; i >= 0; i--) {
        if (all[i].src && all[i].src.indexOf("tracker.js") !== -1) { script = all[i]; break; }
      }
    }
    if (!script) { return; }

    var SITE = script.getAttribute("data-site");
    if (!SITE) { return; }

    // Endpoint = same origin as this script.
    var ENDPOINT;
    try {
      ENDPOINT = new URL("collect.php", script.src).href;
    } catch (e) {
      return;
    }

    // Allow-list of query params that may be read (UTMs only by default).
    // Extend via data-allow-params="a,b,c" if you really need to.
    var ALLOWED = ["utm_source", "utm_medium", "utm_campaign", "utm_term", "utm_content"];
    var extra = script.getAttribute("data-allow-params");
    if (extra) {
      extra.split(",").forEach(function (p) {
        p = p.trim();
        if (p) { ALLOWED.push(p); }
      });
    }

    function qs() {
      var out = {};
      try {
        var sp = new URLSearchParams(window.location.search);
        ALLOWED.forEach(function (k) {
          if (sp.has(k)) { out[k] = String(sp.get(k)).slice(0, 128); }
        });
      } catch (e) {}
      return out;
    }

    function utms() {
      var p = qs();
      return {
        source: p.utm_source || "",
        medium: p.utm_medium || "",
        campaign: p.utm_campaign || "",
        term: p.utm_term || "",
        content: p.utm_content || ""
      };
    }

    // Referrer normalized to "origin + pathname" (no query, no fragment).
    // Same-origin referrers are dropped (internal navigation).
    function referrer() {
      try {
        if (!document.referrer) { return ""; }
        var u = new URL(document.referrer);
        if (u.hostname === window.location.hostname) { return ""; }
        return u.origin + u.pathname;
      } catch (e) { return ""; }
    }

    // Path only (fragment removed; query intentionally excluded).
    function path() {
      var p = window.location.pathname || "/";
      return p.slice(0, 1024);
    }

    function base() {
      return {
        s: SITE,
        h: window.location.hostname,
        la: (navigator.language || "").slice(0, 16),
        sw: (window.screen && window.screen.width) || 0,
        sh: (window.screen && window.screen.height) || 0
      };
    }

    function send(payload) {
      var body = JSON.stringify(payload);
      // text/plain keeps this a CORS "simple request" -> no preflight, and it
      // is delivered even during page unload.
      try {
        if (navigator.sendBeacon) {
          var blob = new Blob([body], { type: "text/plain;charset=UTF-8" });
          if (navigator.sendBeacon(ENDPOINT, blob)) { return; }
        }
      } catch (e) {}
      try {
        fetch(ENDPOINT, {
          method: "POST",
          headers: { "Content-Type": "text/plain;charset=UTF-8" },
          body: body,
          keepalive: true,
          credentials: "omit",
          mode: "cors"
        }).catch(function () {});
      } catch (e) {}
    }

    // Prevent sending the same pageview twice for the same URL.
    var lastView = null;

    function trackPageview() {
      var key = window.location.pathname + window.location.search;
      if (key === lastView) { return; }
      lastView = key;

      var p = base();
      p.t = "pageview";
      p.u = path();
      p.ti = (document.title || "").slice(0, 512);
      p.rf = referrer();
      p.utm = utms();
      send(p);
    }

    function trackEvent(name, opts) {
      if (!name) { return; }
      opts = opts || {};
      var p = base();
      p.t = "event";
      p.u = path();
      p.en = String(name).slice(0, 64);
      p.el = opts.label != null ? String(opts.label).slice(0, 191) : "";
      p.ev = opts.value != null ? String(opts.value).slice(0, 191) : "";
      send(p);
    }

    // Public API.
    var api = {
      trackEvent: trackEvent,
      trackPageview: trackPageview
    };
    window.AnalyticsLite = window.AnalyticsLite || api;

    // Fire the initial pageview without blocking rendering.
    if (document.readyState === "complete" || document.readyState === "interactive") {
      trackPageview();
    } else {
      window.addEventListener("DOMContentLoaded", trackPageview, { once: true });
    }

    // Track client-side route changes (SPA) via History API + popstate.
    try {
      var wrap = function (type) {
        var orig = history[type];
        return function () {
          var rv = orig.apply(this, arguments);
          window.dispatchEvent(new Event("analytics-lite:locationchange"));
          return rv;
        };
      };
      history.pushState = wrap("pushState");
      history.replaceState = wrap("replaceState");
      window.addEventListener("popstate", function () {
        window.dispatchEvent(new Event("analytics-lite:locationchange"));
      });
      window.addEventListener("analytics-lite:locationchange", function () {
        // Reset dedup so the new route is counted.
        lastView = null;
        trackPageview();
      });
    } catch (e) {}
  } catch (e) {
    // Never throw into the host page.
  }
})();
