import {ieFix} from './utils/ie-fix';
import {iosVhFix} from './utils/ios-vh-fix';

import {initFormValidate} from './modules/form/validate-form';
import {initPasswordVisibilityToggle} from './modules/form/init-password-visibility-toggle';

import {initNewsSlider} from './modules/slider/news-slider';
import {initNewsCardSlider} from './modules/slider/news-card-slider';

import {initModals} from './modules/init-modals';
import {initTabs} from './modules/init-tabs';
// import {navOverflow} from './modules/nav-overflow';
import {initUserMenu} from './modules/init-user-menu';
// import {customSelectAction} from './modules/input-select';

import {serchExpand} from './modules/secrch-expand';
import {initAccordion} from './modules/init-accordion';
import './modules/select';
import {initExecutivesModalRender} from './modules/executives-modal';
import {initMap} from './modules/init-map';
import {initBlur} from './modules/link-blur';
import {initEcecutivesTabs} from './modules/init-executives-tab';
import {initCouncilBtnsClickHandler} from './modules/council-modal';
import {initPassForm} from './modules/init-pass-form';
// import {initParticipantSearchList} from './modules/init-participant-search-list';

import {initInputNumbersMask} from './modules/input-mask-numbers';
import {initAddSelects} from './modules/init-add-select';
import {initTooltips} from './modules/init-tooltips';
import {initScrollbar} from './modules/init-scrollbar';
import {preventPropagation} from './modules/prevent-click-propagation';
import {initFlatpickrElements} from './modules/init-flatpickr';
// import {initSearchParticipants} from './modules/init-search-participants';
import {initHistorySlider} from './modules/slider/history-slider';
import {initInputRepeat} from './modules/init-input-repeat';
import {cookieConsentChecker} from './modules/cookie-consent-checker';
import {initBurgerMenu} from './modules/init-burger-menu';

import {initVacationSlider} from './modules/slider/vacation-slider';
import {initAddressSearch} from './modules/init-address-search';

function init() {
    // Utils
    // ---------------------------------

    ieFix();
    iosVhFix();

    // Modules
    // ---------------------------------

    // Form
    initFormValidate();
    initPasswordVisibilityToggle();
    initInputNumbersMask();

    // Slider
    initNewsSlider();
    initVacationSlider();
    initNewsCardSlider();

    initModals();
    initTabs();
    // navOverflow();
    initUserMenu();
    // customSelectAction();
    serchExpand();
    initAccordion();

    initMap();
    initExecutivesModalRender();
    initBlur();
    initEcecutivesTabs();
    initCouncilBtnsClickHandler();
    initPassForm();
    // initParticipantSearchList();

    initAddSelects();
    initTooltips();
    initScrollbar();
    preventPropagation();
    initFlatpickrElements();
    // initSearchParticipants();
    initHistorySlider();
    initInputRepeat();

    cookieConsentChecker();
    initBurgerMenu();
    initAddressSearch();
}

export {init};
