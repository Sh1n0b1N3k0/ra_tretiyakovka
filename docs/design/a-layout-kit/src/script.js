import './js/vendor.js';
import {init} from './js/main.js';
import {eventBus} from '../../bitrix24/src/js/constants.js';
import {initNewsSlider} from './js/modules/slider/news-slider.js';
import {initNewsCardSlider} from './js/modules/slider/news-card-slider.js';
import {initScrollbar} from './js/modules/init-scrollbar.js';
import {initModals} from './js/modules/init-modals';

// Slider
window.initNewsSlider = initNewsSlider;
window.initNewsCardSlider = initNewsCardSlider;
window.initScrollbar = initScrollbar;
window.globalEventBus = eventBus;
window.globalInit = init;
window.globalInitModals = initModals;
