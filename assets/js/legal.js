(function () {
  var sections = document.querySelectorAll('.legal-section[id]');
  var links = document.querySelectorAll('.legal-toc-list a');

  document.querySelectorAll('a[href^="#"]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      var target = document.querySelector(a.getAttribute('href'));
      if (!target) return;
      e.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  function onScroll() {
    var scrollY = window.scrollY + 90;
    var current = '';
    sections.forEach(function (s) {
      if (s.offsetTop <= scrollY) current = s.id;
    });
    links.forEach(function (a) {
      a.classList.toggle('toc-active', a.getAttribute('href') === '#' + current);
    });
  }

  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
})();
