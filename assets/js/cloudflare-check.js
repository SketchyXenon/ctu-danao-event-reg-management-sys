window.ermsCheckpointContinue = function () {
  var form = document.querySelector('.cf-form');
  if (form) form.submit();
};

window.ermsCheckpointError = function () {
  var status = document.getElementById('checkpointStatus');
  if (status) {
    status.textContent = 'Verification is temporarily delayed. Please wait for it to finish.';
  }
};

window.ermsCheckpointExpired = function () {
  var status = document.getElementById('checkpointStatus');
  if (status) {
    status.textContent = 'Verification expired. Please keep this page open while it retries.';
  }
};
