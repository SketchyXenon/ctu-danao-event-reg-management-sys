(function () {
  var btn = document.getElementById('copyCodesBtn');
  if (btn) {
    var codes = JSON.parse(btn.getAttribute('data-codes') || '[]');
    btn.addEventListener('click', function () {
      var text = codes.join('\n');
      var onCopied = function () {
        btn.classList.add('copied');
        btn.innerHTML = '<svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg> Copied!';
      };

      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(onCopied).catch(function () {});
        return;
      }

      var temp = document.createElement('textarea');
      temp.value = text;
      temp.setAttribute('readonly', 'readonly');
      temp.style.position = 'absolute';
      temp.style.left = '-9999px';
      document.body.appendChild(temp);
      temp.select();
      try {
        if (document.execCommand('copy')) {
          onCopied();
        }
      } finally {
        document.body.removeChild(temp);
      }
    });
  }
})();
