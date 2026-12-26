(function () {
  var searchModal = document.getElementById("search-modal");
  var searchInput = document.getElementById("search-input");
  var searchResults = document.getElementById("search-results");
  var searchTrigger = document.getElementById("search-trigger");
  var sidebarToggle = document.getElementById("sidebar-toggle");
  var sidebar = document.getElementById("docs-sidebar");
  var sidebarBackdrop = document.getElementById("sidebar-backdrop");

  var searchIndex = null;
  var activeIndex = -1;

  function isEditableTarget(target) {
    if (!target) return false;
    var tag = target.tagName;
    return tag === "INPUT" || tag === "TEXTAREA" || tag === "SELECT" || target.isContentEditable;
  }

  function loadIndex() {
    if (searchIndex) return Promise.resolve(searchIndex);
    return fetch("/search.json")
      .then(function (res) {
        if (!res.ok) throw new Error("Gagal memuat indeks pencarian");
        return res.json();
      })
      .then(function (data) {
        searchIndex = Array.isArray(data) ? data : [];
        return searchIndex;
      })
      .catch(function () {
        searchIndex = [];
        return searchIndex;
      });
  }

  function renderResults(items, query) {
    searchResults.innerHTML = "";
    activeIndex = -1;

    if (!items.length) {
      var empty = document.createElement("li");
      empty.className = "search-empty";
      empty.textContent = query ? "Tidak ada hasil untuk \"" + query + "\"." : "Ketik kata kunci untuk mencari panduan.";
      searchResults.appendChild(empty);
      return;
    }

    items.slice(0, 10).forEach(function (item, idx) {
      var li = document.createElement("li");
      li.className = "search-result-item";
      li.setAttribute("role", "option");
      li.setAttribute("aria-selected", idx === 0 ? "true" : "false");

      var link = document.createElement("a");
      link.href = item.url;

      var title = document.createElement("span");
      title.className = "search-result-title";
      title.textContent = item.title;

      var desc = document.createElement("span");
      desc.className = "search-result-desc";
      desc.textContent = (query ? (item._snippet || "") : "") || item.description || item.category || "";

      link.appendChild(title);
      link.appendChild(desc);
      li.appendChild(link);
      searchResults.appendChild(li);
    });

    activeIndex = 0;
  }

  function extractSnippet(content, tokens) {
    if (!content || !tokens || !tokens.length) return "";
    var lower = content.toLowerCase();
    var matchIdx = -1;
    for (var i = 0; i < tokens.length; i++) {
      var idx = lower.indexOf(tokens[i]);
      if (idx !== -1) {
        matchIdx = idx;
        break;
      }
    }
    if (matchIdx === -1) return "";
    var start = Math.max(0, matchIdx - 50);
    var end = Math.min(content.length, matchIdx + 90);
    var snippet = content.slice(start, end).trim();
    if (start > 0) snippet = "..." + snippet;
    if (end < content.length) snippet = snippet + "...";
    return snippet;
  }

  function performSearch(query) {
    var q = (query || "").trim().toLowerCase();
    loadIndex().then(function (data) {
      if (!q) {
        renderResults(data, "");
        return;
      }
      var tokens = q.split(/\s+/).filter(Boolean);
      var ranked = [];
      for (var i = 0; i < data.length; i++) {
        var item = data[i];
        var title = (item.title || "").toLowerCase();
        var desc = (item.description || "").toLowerCase();
        var category = (item.category || "").toLowerCase();
        var content = (item.content || "").toLowerCase();
        var haystack = title + " " + desc + " " + category + " " + content;

        var allMatch = true;
        var score = 0;
        for (var t = 0; t < tokens.length; t++) {
          var tok = tokens[t];
          if (haystack.indexOf(tok) === -1) {
            allMatch = false;
            break;
          }
          if (title.indexOf(tok) !== -1) score += 10;
          if (desc.indexOf(tok) !== -1 || category.indexOf(tok) !== -1) score += 5;
          if (content.indexOf(tok) !== -1) score += 2;
        }
        if (!allMatch) continue;
        if (title.indexOf(q) !== -1) score += 20;

        var matchedContent = content.indexOf(tokens[0]) !== -1 || tokens.some(function (tok) { return content.indexOf(tok) !== -1; });
        var resultItem = Object.assign({}, item, {
          _score: score,
          _snippet: matchedContent ? extractSnippet(item.content || "", tokens) : ""
        });
        ranked.push(resultItem);
      }
      ranked.sort(function (a, b) {
        return b._score - a._score;
      });
      renderResults(ranked, query);
    });
  }

  function openSearch() {
    if (!searchModal) return;
    searchModal.hidden = false;
    searchInput.value = "";
    performSearch("");
    setTimeout(function () {
      searchInput.focus();
    }, 10);
  }

  function closeSearch() {
    if (!searchModal) return;
    searchModal.hidden = true;
    activeIndex = -1;
  }

  function updateSelection(newIndex) {
    var options = searchResults.querySelectorAll(".search-result-item");
    if (!options.length) return;
    if (newIndex < 0) newIndex = options.length - 1;
    if (newIndex >= options.length) newIndex = 0;

    options.forEach(function (el, idx) {
      el.setAttribute("aria-selected", idx === newIndex ? "true" : "false");
    });
    activeIndex = newIndex;
    options[activeIndex].scrollIntoView({ block: "nearest" });
  }

  function openSidebar() {
    if (!sidebar) return;
    sidebar.classList.add("is-open");
    if (sidebarBackdrop) sidebarBackdrop.hidden = false;
    if (sidebarToggle) sidebarToggle.setAttribute("aria-expanded", "true");
  }

  function closeSidebar() {
    if (!sidebar) return;
    sidebar.classList.remove("is-open");
    if (sidebarBackdrop) sidebarBackdrop.hidden = true;
    if (sidebarToggle) sidebarToggle.setAttribute("aria-expanded", "false");
  }

  if (searchTrigger) {
    searchTrigger.addEventListener("click", openSearch);
  }

  if (searchModal) {
    searchModal.addEventListener("click", function (e) {
      if (e.target.hasAttribute("data-close-search")) {
        closeSearch();
      }
    });
  }

  if (searchInput) {
    searchInput.addEventListener("input", function (e) {
      performSearch(e.target.value);
    });
  }

  if (sidebarToggle) {
    sidebarToggle.addEventListener("click", function () {
      if (sidebar.classList.contains("is-open")) {
        closeSidebar();
      } else {
        openSidebar();
      }
    });
  }

  if (sidebarBackdrop) {
    sidebarBackdrop.addEventListener("click", closeSidebar);
  }

  document.addEventListener("keydown", function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === "k") {
      e.preventDefault();
      openSearch();
      return;
    }

    if (e.key === "/" && !isEditableTarget(e.target) && searchModal.hidden) {
      e.preventDefault();
      openSearch();
      return;
    }

    if (e.key === "Escape") {
      if (!searchModal.hidden) {
        e.preventDefault();
        closeSearch();
        return;
      }
      if (sidebar && sidebar.classList.contains("is-open")) {
        closeSidebar();
      }
      return;
    }

    if (!searchModal.hidden) {
      if (e.key === "ArrowDown") {
        e.preventDefault();
        updateSelection(activeIndex + 1);
      } else if (e.key === "ArrowUp") {
        e.preventDefault();
        updateSelection(activeIndex - 1);
      } else if (e.key === "Enter") {
        var selected = searchResults.querySelector('.search-result-item[aria-selected="true"] a');
        if (selected) {
          e.preventDefault();
          window.location.href = selected.getAttribute("href");
        }
      }
    }
  });

  try {
    var rawPath = (window.location.pathname || "/").replace(/^\/+|\/+$/g, "");
    var pageSlug = rawPath === ""
      ? "beranda"
      : rawPath.toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_+|_+$/g, "").slice(0, 80);
    if (!pageSlug) pageSlug = "beranda";

    var renderDocsViews = function (views) {
      var viewsEl = document.getElementById("docs-page-views");
      if (!viewsEl || typeof views !== "number" || !isFinite(views)) return;
      var hasPrev = viewsEl.parentElement && viewsEl.parentElement.textContent.trim() !== "";
      viewsEl.textContent = (hasPrev ? " · " : "") + views.toLocaleString("id-ID") + " kali dilihat";
      viewsEl.hidden = false;
    };

    var cacheKey = "docs_views_" + pageSlug;
    var cachedViews = null;
    try { cachedViews = sessionStorage.getItem(cacheKey); } catch (_) {}
    if (cachedViews !== null && /^\d+$/.test(cachedViews)) {
      renderDocsViews(parseInt(cachedViews, 10));
    } else {
      fetch("https://docs-bi.ukmipolmed.my.id/hit?page=" + encodeURIComponent(pageSlug), {
        method: "POST",
        keepalive: true
      })
        .then(function (res) { return res.ok ? res.json() : null; })
        .then(function (data) {
          if (!data || typeof data.views !== "number") return;
          try { sessionStorage.setItem(cacheKey, String(data.views)); } catch (_) {}
          renderDocsViews(data.views);
        })
        .catch(function () {});
    }
  } catch (_) {}
})();
