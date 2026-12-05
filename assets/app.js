// Small enhancements only: the site works fully without JavaScript.
document.addEventListener('DOMContentLoaded', function () {
  var header = document.getElementById('siteHeader');
  if (!header) return;
  var button = header.querySelector('.hamburger');
  if (button) {
    button.addEventListener('click', function () {
      var open = header.classList.toggle('open');
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
      button.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    });
  }
  var onScroll = function () { header.classList.toggle('scrolled', window.pageYOffset > 60); };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();
});
