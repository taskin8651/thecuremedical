/* The Cure Medicall Hall - public site behaviour. No framework, no storage of personal data. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

  $$('[data-password-toggle]').forEach(function (button) {
    var input = document.getElementById(button.getAttribute('aria-controls'));
    var icon = $('i', button);
    button.addEventListener('click', function () {
      var showPassword = input.type === 'password';
      input.type = showPassword ? 'text' : 'password';
      icon.classList.toggle('bi-eye', !showPassword);
      icon.classList.toggle('bi-eye-slash', showPassword);
      button.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
    });
    button.hidden = false;
  });

  // Featured products on the homepage
  var heroControls = $('[data-hero-controls]');
  if (heroControls) {
    var hero = $('#heroSlider');
    var track = $('#heroSlides', hero);
    var slides = $$('.home-hero__panel', track);
    var dots = $$('[data-hero-dot]', heroControls);
    var rotation = $('[data-hero-rotation]', heroControls);
    var status = $('[data-hero-status]', heroControls);
    var allowAutoplay = window.matchMedia('(min-width: 768px) and (prefers-reduced-motion: no-preference)');
    var activeSlide = 0;
    var rotationTimer;
    var paused = false;
    var touchStart;

    function showSlide(index, announce) {
      slides[activeSlide].hidden = true;
      dots[activeSlide].removeAttribute('aria-current');
      activeSlide = (index + slides.length) % slides.length;
      slides[activeSlide].hidden = false;
      dots[activeSlide].setAttribute('aria-current', 'true');
      if (announce) status.textContent = $('h1', slides[activeSlide]).textContent;
    }

    function updateRotation() {
      clearInterval(rotationTimer);
      rotation.hidden = !allowAutoplay.matches;
      rotation.setAttribute('aria-label', paused ? 'Play slideshow' : 'Pause slideshow');
      $('i', rotation).className = paused ? 'bi bi-play-fill' : 'bi bi-pause-fill';

      if (allowAutoplay.matches && !paused && !document.hidden && !hero.matches(':hover')) {
        rotationTimer = setInterval(function () { showSlide(activeSlide + 1); }, 7000);
      }
    }

    function chooseSlide(index) {
      showSlide(index, true);
      paused = true;
      updateRotation();
    }

    $$('[data-hero-step]', heroControls).forEach(function (button) {
      button.addEventListener('click', function () { chooseSlide(activeSlide + Number(button.dataset.heroStep)); });
    });
    dots.forEach(function (dot, index) {
      dot.addEventListener('click', function () { chooseSlide(index); });
    });
    rotation.addEventListener('click', function () { paused = !paused; updateRotation(); });
    hero.addEventListener('focusin', function (event) {
      if (event.target === rotation) return;
      paused = true;
      updateRotation();
    });
    hero.addEventListener('mouseenter', updateRotation);
    hero.addEventListener('mouseleave', updateRotation);
    document.addEventListener('visibilitychange', updateRotation);
    allowAutoplay.addEventListener('change', updateRotation);

    track.addEventListener('touchstart', function (event) {
      touchStart = event.touches.length === 1 ? event.touches[0] : null;
    }, { passive: true });
    track.addEventListener('touchcancel', function () { touchStart = null; });
    track.addEventListener('touchend', function (event) {
      if (!touchStart || event.touches.length) return;
      var touchEnd = event.changedTouches[0];
      var horizontal = touchEnd.clientX - touchStart.clientX;
      var vertical = touchEnd.clientY - touchStart.clientY;
      touchStart = null;
      if (Math.abs(horizontal) > 55 && Math.abs(horizontal) > 1.5 * Math.abs(vertical)) {
        chooseSlide(activeSlide + (horizontal < 0 ? 1 : -1));
      }
    }, { passive: true });

    heroControls.hidden = false;
    updateRotation();
  }

  // Open gallery, product, brand and category images in the shared image modal.
  var galleryModal = $('#galleryImageModal');
  if (galleryModal) {
    var galleryTriggers = $$('.gallery-modal-trigger');
    var galleryIndex = 0;
    galleryModal.addEventListener('show.bs.modal', function (event) {
      var trigger = event.relatedTarget;
      if (!trigger) return;
      galleryIndex = galleryTriggers.indexOf(trigger);
      setGalleryImage(galleryIndex);
    });
    function setGalleryImage(index) {
      if (!galleryTriggers.length) return;
      galleryIndex = (index + galleryTriggers.length) % galleryTriggers.length;
      var trigger = galleryTriggers[galleryIndex];
      var image = $('#galleryImageModalPhoto', galleryModal);
      var title = $('#galleryImageModalTitle', galleryModal);
      var type = $('#galleryImageModalType', galleryModal);
      var count = $('#galleryImageModalCount', galleryModal);
      image.src = trigger.getAttribute('data-gallery-image') || '';
      image.alt = trigger.getAttribute('data-gallery-title') || '';
      title.textContent = trigger.getAttribute('data-gallery-title') || '';
      type.textContent = trigger.getAttribute('data-gallery-type') || '';
      count.textContent = (galleryIndex + 1) + ' / ' + galleryTriggers.length;
      $$('.gallery-modal-nav', galleryModal).forEach(function (button) { button.hidden = galleryTriggers.length < 2; });
    }
    $$('.gallery-modal-nav', galleryModal).forEach(function (button) {
      button.addEventListener('click', function () {
        setGalleryImage(galleryIndex + (button.getAttribute('data-gallery-nav') === 'next' ? 1 : -1));
      });
    });
    galleryModal.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowRight' && galleryTriggers.length > 1) { event.preventDefault(); setGalleryImage(galleryIndex + 1); }
      if (event.key === 'ArrowLeft' && galleryTriggers.length > 1) { event.preventDefault(); setGalleryImage(galleryIndex - 1); }
    });
    galleryModal.addEventListener('hidden.bs.modal', function () {
      var image = $('#galleryImageModalPhoto', galleryModal);
      if (image) image.removeAttribute('src');
    });
  }

  // Back to top
  var top = $('#toTop');
  if (top) {
    window.addEventListener('scroll', function () { top.classList.toggle('show', window.scrollY > 500); }, { passive: true });
    top.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: 'smooth' }); });
  }

  // Reveal on scroll
  var els = $$('.reveal');
  if (!('IntersectionObserver' in window)) { els.forEach(function (e) { e.classList.add('in'); }); }
  else {
    var io = new IntersectionObserver(function (en) { en.forEach(function (x) { if (x.isIntersecting) { x.target.classList.add('in'); io.unobserve(x.target); } }); }, { threshold: .12 });
    els.forEach(function (e) { io.observe(e); });
  }

  // Client-side hints on enquiry forms (the server validates everything again)
  $$('form[data-enquiry]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!f.checkValidity()) { e.preventDefault(); f.classList.add('was-validated'); var bad = f.querySelector(':invalid'); if (bad) bad.focus(); return; }
      var b = f.querySelector('button[type=submit]');
      if (b) setTimeout(function () { b.disabled = true; }, 0);
    });
  });
})();
