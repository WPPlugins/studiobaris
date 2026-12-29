/* Lightbox for project photos. */
(function () {
  if (window.studiobarisLightboxReady) return;
  window.studiobarisLightboxReady = true;
  var L = window.studiobarisLightbox || {};

  var lb = document.createElement('div');
  lb.className = 'studiobaris-lightbox';
  lb.setAttribute('role', 'dialog');
  lb.setAttribute('aria-modal', 'true');
  lb.innerHTML =
    '<button class="studiobaris-lightbox-close" aria-label="' + (L.close || 'Close') + '" type="button">&#10005;</button>' +
    '<button class="studiobaris-lightbox-prev" aria-label="' + (L.previous || 'Previous') + '" type="button">&#8249;</button>' +
    '<img alt="">' +
    '<button class="studiobaris-lightbox-next" aria-label="' + (L.next || 'Next') + '" type="button">&#8250;</button>';
  document.body.appendChild(lb);
  var lbImg = lb.querySelector('img');
  var btnPrev = lb.querySelector('.studiobaris-lightbox-prev');
  var btnNext = lb.querySelector('.studiobaris-lightbox-next');

  // Alle foto's van hetzelfde project vormen samen één galerij.
  var groep = [];
  var idx = 0;

  function toon(i) {
    if (!groep.length) return;
    idx = (i + groep.length) % groep.length;
    lbImg.src = groep[idx].src;
    lbImg.alt = groep[idx].alt || '';
    var meer = groep.length > 1;
    btnPrev.style.display = meer ? '' : 'none';
    btnNext.style.display = meer ? '' : 'none';
  }
  function openVan(imgEl) {
    var scope = (imgEl.closest && imgEl.closest('.studiobaris-project')) || document;
    var imgs = [].slice.call(scope.querySelectorAll('[data-studiobaris-lightbox]'));
    groep = imgs.map(function (im) { return { src: im.getAttribute('data-studiobaris-lightbox') || im.src, alt: im.alt }; });
    var start = imgs.indexOf(imgEl);
    toon(start < 0 ? 0 : start);
    lb.classList.add('is-active');
    document.body.style.overflow = 'hidden';
  }
  function sluit() {
    lb.classList.remove('is-active');
    lbImg.src = '';
    groep = [];
    document.body.style.overflow = '';
  }

  document.addEventListener('click', function (e) {
    var t = e.target;
    if (t && t.tagName === 'IMG' && t.hasAttribute('data-studiobaris-lightbox')) {
      e.preventDefault();
      openVan(t);
    }
  });
  btnPrev.addEventListener('click', function (e) { e.stopPropagation(); toon(idx - 1); });
  btnNext.addEventListener('click', function (e) { e.stopPropagation(); toon(idx + 1); });
  lb.addEventListener('click', function (e) {
    if (e.target === lb || (e.target.classList && e.target.classList.contains('studiobaris-lightbox-close'))) {
      sluit();
    }
  });
  document.addEventListener('keydown', function (e) {
    if (!lb.classList.contains('is-active')) return;
    if (e.key === 'Escape') sluit();
    else if (e.key === 'ArrowLeft') toon(idx - 1);
    else if (e.key === 'ArrowRight') toon(idx + 1);
  });
  // Swipe op mobiel om door te bladeren.
  var x0 = null;
  lb.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
  lb.addEventListener('touchend', function (e) {
    if (x0 === null) return;
    var dx = e.changedTouches[0].clientX - x0;
    if (Math.abs(dx) > 40) toon(idx + (dx < 0 ? 1 : -1));
    x0 = null;
  }, { passive: true });
})();

/* Arrows for the sliding rows (reviews and recent projects). */
(function () {
  function init(wrap) {
    var rij = wrap.querySelector('.studiobaris-schuif-rij');
    var vorige = wrap.querySelector('.studiobaris-pijl-vorige');
    var volgende = wrap.querySelector('.studiobaris-pijl-volgende');
    if (!rij || !vorige || !volgende) return;
    function stap() {
      var kaart = rij.firstElementChild;
      return kaart ? kaart.getBoundingClientRect().width + 16 : rij.clientWidth * 0.8;
    }
    function bij() {
      vorige.hidden = rij.scrollLeft <= 2;
      volgende.hidden = rij.scrollLeft + rij.clientWidth >= rij.scrollWidth - 2;
    }
    vorige.addEventListener('click', function () { rij.scrollBy({ left: -stap(), behavior: 'smooth' }); });
    volgende.addEventListener('click', function () { rij.scrollBy({ left: stap(), behavior: 'smooth' }); });
    rij.addEventListener('scroll', bij, { passive: true });
    window.addEventListener('resize', bij);
    bij();
  }
  function start() {
    var w = document.querySelectorAll('.studiobaris-schuif');
    for (var i = 0; i < w.length; i++) init(w[i]);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
