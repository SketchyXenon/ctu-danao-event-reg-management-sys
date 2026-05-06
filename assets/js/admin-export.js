/* ============================================================
   ERMS Admin — export print/save helper
   Used only by admin/export.php.
   ============================================================ */

(function () {
  var closeBtn = document.getElementById('pdfCloseBtn');
  var printBtn = document.getElementById('pdfPrintBtn');

  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      window.close();
    });
  }

  if (printBtn) {
    printBtn.addEventListener('click', function () {
      window.print();
    });
  }

  window.addEventListener('load', function () {
    setTimeout(function () {
      window.print();
    }, 800);
  });
})();
