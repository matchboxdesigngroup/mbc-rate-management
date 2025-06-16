import Swiper from 'swiper/bundle';
import 'swiper/css/bundle';

/**
 * Initialize Swiper with settings.
 */
function ratesSwiperInit() {
  const swiper = new Swiper('.rates-slider', {
    autoplay: true,
    effect: 'fade',
    fadeEffect: {
      crossFade: true,
    },
    loop: true,
    slidesPerView: 1,
    spaceBetween: 0,
    pagination: {
      el: '.swiper-pagination',
      clickable: true,
    },
  });
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', ratesSwiperInit);
