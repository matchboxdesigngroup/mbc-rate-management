import Swiper from 'swiper/bundle';
import 'swiper/css/bundle';

/**
 * Initialize Swiper on each rates slider.
 *
 * Autoplay pauses on hover and keyboard focus, and is off for a single slide
 * and for visitors who prefer reduced motion.
 */
function ratesSwiperInit() {
  const reduceMotion = window.matchMedia(
    '(prefers-reduced-motion: reduce)',
  ).matches;

  document.querySelectorAll('.rates-slider').forEach((el) => {
    const rotates = el.querySelectorAll('.swiper-slide').length > 1;
    const autoplay = rotates && !reduceMotion;

    const swiper = new Swiper(el, {
      autoplay: autoplay ? { pauseOnMouseEnter: true } : false,
      effect: 'fade',
      fadeEffect: {
        crossFade: true,
      },
      loop: rotates,
      slidesPerView: 1,
      spaceBetween: 0,
      pagination: {
        el: el.querySelector('.swiper-pagination'),
        clickable: true,
      },
    });

    if (autoplay) {
      el.addEventListener('focusin', () => swiper.autoplay.stop());
      el.addEventListener('focusout', (event) => {
        if (!el.contains(event.relatedTarget)) {
          swiper.autoplay.start();
        }
      });
    }
  });
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', ratesSwiperInit);
