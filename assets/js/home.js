(function () {
  var body = document.body;
  if (!body || !body.classList.contains('home-page')) return;

  var drawer = document.getElementById('navDrawer');
  var overlay = document.getElementById('navOverlay');
  var hamburger = document.getElementById('navHamburger');
  var mobileToggle = document.getElementById('themeToggleMobile');

  function currentTheme() {
    return document.documentElement.getAttribute('data-theme') || 'dark';
  }

  function setTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    try {
      localStorage.setItem('erms-theme', theme);
    } catch (e) {}
  }

  setTheme(currentTheme());

  if (mobileToggle) {
    mobileToggle.addEventListener('click', function () {
      var next = currentTheme() === 'dark' ? 'light' : 'dark';
      setTheme(next);
    });
  }

  if (window.MutationObserver) {
    var themeObserver = new MutationObserver(function (mutations) {
      for (var i = 0; i < mutations.length; i++) {
        if (mutations[i].attributeName === 'data-theme') {
          break;
        }
      }
    });
    themeObserver.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ['data-theme'],
    });
  }

  function openDrawer() {
    if (!drawer || !overlay || !hamburger) return;
    drawer.classList.add('open');
    overlay.classList.add('open');
    hamburger.classList.add('open');
    hamburger.setAttribute('aria-expanded', 'true');
    document.body.classList.add('nav-drawer-open');
  }

  function closeDrawer() {
    if (!drawer || !overlay || !hamburger) return;
    drawer.classList.remove('open');
    overlay.classList.remove('open');
    hamburger.classList.remove('open');
    hamburger.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('nav-drawer-open');
  }

  if (hamburger) hamburger.addEventListener('click', openDrawer);
  if (overlay) overlay.addEventListener('click', closeDrawer);

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && drawer && drawer.classList.contains('open')) {
      closeDrawer();
    }
  });

  if (drawer) {
    drawer.querySelectorAll('a[href^="#"]').forEach(function (link) {
      link.addEventListener('click', closeDrawer);
    });
  }

  var pageTitle = body.dataset.pageTitle || document.title;
  var pageDesc = body.dataset.pageDesc || '';
  var pageUrl = body.dataset.pageUrl || window.location.href;
  var pageImage = body.dataset.pageImage || '';
  var orgName = body.dataset.orgName || pageTitle;

  var jsonLd = {
    '@context': 'https://schema.org',
    '@graph': [
      {
        '@type': 'Organization',
        name: orgName,
        url: pageUrl,
        logo: pageImage,
        description: pageDesc,
      },
      {
        '@type': 'WebSite',
        name: pageTitle,
        url: pageUrl,
        description: pageDesc,
      },
    ],
  };

  var existing = document.getElementById('home-jsonld');
  if (existing) existing.remove();

  var script = document.createElement('script');
  script.type = 'application/ld+json';
  script.id = 'home-jsonld';
  script.textContent = JSON.stringify(jsonLd, null, 2);
  document.head.appendChild(script);
})();
