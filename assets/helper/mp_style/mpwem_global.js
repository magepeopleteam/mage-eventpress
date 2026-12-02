//======================================================Price Format==============//
function mpwem_price_format(price) {
    if (typeof price === 'string') {
        price = Number(price);
    }
    price = price.toFixed(mpwem_num_of_decimal);
    let total_part = price.toString().split(".");
    total_part[0] = total_part[0].replace(/\B(?=(\d{3})+(?!\d))/g, mpwem_currency_thousands_separator);
    price = total_part.join(mpwem_currency_decimal);
    let price_text = '';
    if (mpwem_currency_position === 'right') {
        price_text = price + mpwem_currency_symbol;
    } else if (mpwem_currency_position === 'right_space') {
        price_text = price + '&nbsp;' + mpwem_currency_symbol;
    } else if (mpwem_currency_position === 'left') {
        price_text = mpwem_currency_symbol + price;
    } else {
        price_text = mpwem_currency_symbol + '&nbsp;' + price;
    }
    return price_text;
}
//=======================================================Loader==============//
function mpwem_loader(target) {
    if (target.find('div[class*="dLoader"]').length < 1) {
        target.addClass('pRelative').append('<div class="dLoader"><span class="fas fa-spinner fa-pulse"></span></div>');
    }
}
function mpwem_loader_xs(target) {
    if (target.find('div[class*="dLoader"]').length < 1) {
        target.addClass('pRelative').append('<div class="dLoader_xs"><span class="fas fa-spinner fa-pulse"></span></div>');
    }
}
function mpwem_loader_spin(target) {
    target.css('position', 'relative');
    target.append('<div class="spinner_loading"><div class="icon_loader"><span class="fas fa-spinner fa-pulse"></span></div></div>');
}
function mpwem_loader_spin_xs(target) {
    target.css('position', 'relative');
    target.append('<div class="spinner_loading"><div class="icon_loader_xs"><span class="fas fa-spinner fa-pulse"></span></div></div>');
}
function mpwem_loader_spin_remove(target) {
    target.find('.spinner_loading').remove();
}
function mpwem_loader_simple(target) {
    if (target.find('div[class*="simpleSpinner"]').length < 1) {
        target.addClass('pRelative').append('<div class="simpleSpinner"><span class="fas fa-spinner fa-pulse"></span></div>');
    }
}
function mpwem_loader_simple_remove(target = jQuery('body')) {
    target.removeClass('noScroll');
    target.removeClass('pRelative').find('div[class*="simpleSpinner"]').remove();
}
function mpwem_loader_body() {
    let body = jQuery('body');
    if (body.find('div[class*="dLoader"]').length < 1) {
        body.addClass('noScroll').append('<div class="dLoader _p_fixed"><span class="fas fa-spinner fa-pulse"></span></div>');
    }
}
function mpwem_loader_body_xs() {
    let body = jQuery('body');
    if (body.find('div[class*="dLoader"]').length < 1) {
        body.addClass('noScroll').append('<div class="dLoader_xs _p_fixed"><span class="fas fa-spinner fa-pulse"></span></div>');
    }
}
function mpwem_loader_circle(target) {
    if (target.find('div[class*="dLoader"]').length < 1) {
        target.addClass('pRelative').append('<div class="dLoader border_spin_loader"><span class="circle"></span></div>');
    }
}
function mpwem_loader_circle_xs_circle(target) {
    if (target.find('div[class*="dLoader"]').length < 1) {
        target.addClass('pRelative').append('<div class="dLoader_xs border_spin_loader"><span class="circle"></span></div>');
    }
}
function mpwem_loader_remove(target = jQuery('body')) {
    target.removeClass('noScroll');
    target.removeClass('pRelative').find('div[class*="dLoader"]').remove();
}
function mpwem_loader_placeholder(target) {
    target.addClass('mpwem_loader_placeholder');
}
function mpwem_loader_placeholder_remove(target) {
    target.each(function () {
        target.removeClass('mpwem_loader_placeholder');
    })
}
function mpwem_mark_slider_areas_ready() {
    jQuery('.mpwem_slider_area.is-loading').each(function () {
        var $area = jQuery(this);
        $area.find('.sliderAllItem [data-bg-image], .sliderShowcase [data-bg-image], .post_thumb img').each(function () {
            var $el = jQuery(this);
            if ($el.is('img')) {
                return;
            }
            var bg_url = $el.data('bg-image');
            if (!bg_url) {
                return;
            }
            if ($el.css('background-image') === 'none' || !$el.css('background-image')) {
                $el.css({
                    'background-image': 'url("' + bg_url + '")',
                    'background-size': 'cover',
                    'background-position': 'center center',
                    'background-repeat': 'no-repeat'
                });
            }
        });
        var $sliderAll = $area.find('.sliderAllItem').first();
        if ($sliderAll.length && typeof mpwem_slider_resize === 'function') {
            mpwem_slider_resize($sliderAll);
        }
        $area.removeClass('is-loading').addClass('is-ready').attr('data-slider-ready', '1');
    });
}
//======================================================Page Scroll==============//
function mpwem_page_scroll_to(target) {
    jQuery('html, body').animate({
        scrollTop: target.offset().top -= 150
    }, 1000);
}
//====================================================Load Date picker==============//
// Shared picker options used by both the public ticket-booking page
// (mpwem_script.js reads window.mpwemDateData) and the admin popup
// (this file). The data is emitted as <script>window.mpwemDateData =
// {...}</script> inline by MPWEM_Global_Function::enqueue_date_picker()
// on every popup AJAX render, so opening popup A then popup B always
// reuses popup B's restrictions.
function mpwem_date_picker_options() {
    var data = (typeof window.mpwemDateData !== 'undefined') ? window.mpwemDateData : null;
    var availableDates = (data && Array.isArray(data.availableDates)) ? data.availableDates : [];
    var opts = {
        dateFormat: mpwem_date_format,
        //showButtonPanel: true,
        minDate: new Date(),
        autoSize: true,
        changeMonth: true,
        changeYear: true,
        yearRange: '1900:' + (new Date().getFullYear() + 10), // from 1900 to 10 years ahead
        onSelect: function (dateString, data) {
            var date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
            jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
        },
    };
    if (data && data.minDate && typeof data.minDate.year === 'number') {
        opts.minDate = new window.Date(data.minDate.year, data.minDate.month, data.minDate.day);
    }
    if (data && data.maxDate && typeof data.maxDate.year === 'number') {
        opts.maxDate = new window.Date(data.maxDate.year, data.maxDate.month, data.maxDate.day);
    }
    if (availableDates.length > 0) {
        opts.beforeShowDay = function (date) {
            var d = date.getDate();
            var m = date.getMonth() + 1;
            var y = date.getFullYear();
            var dmy = d + '-' + m + '-' + y;
            if (jQuery.inArray(dmy, availableDates) !== -1) {
                return [true, "", "Available"];
            }
            return [false, "", "Unavailable"];
        };
    }
    return opts;
}
function mpwem_load_date_picker(parent = jQuery('.mpwem_style')) {
    parent.find(".date_type.hasDatepicker").each(function () {
        jQuery(this).removeClass('hasDatepicker').attr('id', '').removeData('datepicker').unbind();
    }).promise().done(function () {
        parent.find(".date_type").datepicker({
            dateFormat: mpwem_date_format,
            //showButtonPanel: true,
            autoSize: true,
            changeMonth: true,
            changeYear: true,
            yearRange: '1900:' + (new Date().getFullYear() + 10), // from 1900 to 10 years ahead
            onSelect: function (dateString, data) {
                let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
            },
        });
        // parent.find("#mep_load_date_picker").datepicker({
        //     dateFormat: mpwem_date_format,
        //     //showButtonPanel: true,
        //     autoSize: true,
        //     changeMonth: true,
        //     changeYear: true,
        //     yearRange: '1900:' + (new Date().getFullYear() + 10), // from 1900 to 10 years ahead
        //     onSelect: function (dateString, data) {
        //         let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
        //         jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
        //     },
        // });
    });
    parent.find(".new-date_type.hasDatepicker").each(function () {
        jQuery(this).removeClass('hasDatepicker').attr('id', '').removeData('datepicker').unbind();
    }).promise().done(function () {
        parent.find(".new-date_type").datepicker(mpwem_date_picker_options());
    });
    parent.find(".new-particular-date_type.hasDatepicker").each(function () {
        jQuery(this).removeClass('hasDatepicker').attr('id', '').removeData('datepicker').unbind();
    }).promise().done(function () {
        parent.find(".new-particular-date_type").datepicker({
            dateFormat: mpwem_date_format,
            //showButtonPanel: true,
            minDate: new Date(),
            autoSize: true,
            changeMonth: true,
            changeYear: true,
            yearRange: '1900:' + (new Date().getFullYear() + 10), // from 1900 to 10 years ahead
            onSelect: function (dateString, data) {
                let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
            },
        });
    });
    parent.find(".new-date_type-new.hasDatepicker").each(function () {
        jQuery(this).removeClass('hasDatepicker').attr('id', '').removeData('datepicker').unbind();
    }).promise().done(function () {
        parent.find(".new-date_type-new").datepicker({
            dateFormat: mpwem_date_format,
            //showButtonPanel: true,
            //minDate: new Date(),
            autoSize: true,
            changeMonth: true,
            changeYear: true,
            yearRange: '1900:' + (new Date().getFullYear() + 10), // from 1900 to 10 years ahead
            onSelect: function (dateString, data) {
                let date = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                jQuery(this).closest('label').find('input[type="hidden"]').val(date).trigger('change');
            },
        });
    });
}
//========================================================Alert==============//
function mpwem_alert($this, attr = 'alert') {
    alert($this.data(attr));
}
//=====================================================Load initial=================//
(function ($) {
    "use strict";
    $(document).ready(function () {
        mpwem_load_date_picker();
        $("div.mpwem_style .date_type").on("keydown", function (e) {
            e.preventDefault();
        });
        $("div.mpwem_style .mpwem_date_reset").on("click", function () {
            let parent = $(this).closest('label');
            parent.find('input').val('');
            parent.find('.date_type.hasDatepicker').datepicker('setDate', null);
        });
    });
}(jQuery));
//====================================================================Load Bg Image=================//
function mpwem_load_bg_image() {
    jQuery('body').find('div.mpwem_style [data-bg-image]:visible').each(function () {
        let target = jQuery(this);
        if (target.closest('.sliderAllItem').length === 0) {
            let width = target.outerWidth();
            let height = target.outerHeight();
            if (target.css('background-image') === 'none' || width === 0 || height === 0) {
                let bg_url = target.data('bg-image');
                if (!bg_url || bg_url.width === 0 || bg_url.width === 'undefined') {
                    bg_url = mpwem_empty_image_url;
                }
                mpwem_resize_bg_image_area(target, bg_url);
                target.css('background-image', 'url("' + bg_url + '")').promise().done(function () {
                    mpwem_loader_remove(jQuery(this));
                });
            }
        }
    });
    jQuery('body').find('div.mpwem_style .sliderAllItem').each(function () {
        let target = jQuery(this);
        mpwem_slider_resize(target)
    });
    return true;
}
function mpwem_slider_resize(target) {
    let all_height = [];
    let totalHeight = 0;
    let imgCount = 0;
    let main_div_width = target.innerWidth();
    //console.log(main_div_width);
    let item_count = target.find('.sliderItem').length;
    target.find('[data-bg-image]').each(function () {
        let width = jQuery(this).outerWidth();
        let height = jQuery(this).outerHeight();
        // if (jQuery(this).css('background-image') === 'none' || width === 0 || height === 0) {
        let bg_url = jQuery(this).data('bg-image');
        if (!bg_url || bg_url.width === 0 || bg_url.width === 'undefined') {
            bg_url = mpwem_empty_image_url;
        }
        let imgWidth = jQuery(this).data('width');
        let imgHeight = jQuery(this).data('height');
        all_height.push(imgHeight);
        totalHeight = totalHeight + (imgHeight * main_div_width) / imgWidth;
        imgCount++;
        if (imgCount === item_count) {
            let slider_height_type = target.closest('.superSlider').find('input[name="slider_height_type"]').val();
            let height_content = totalHeight / imgCount;
            if (slider_height_type === 'min') {
                height_content = Math.min(...all_height);
                target.find('.sliderItem').css({"min-height": height_content});
                target.find('.sliderItem').css({"max-height": height_content});
            } else if (slider_height_type === 'max') {
                height_content = Math.max(...all_height);
                target.find('.sliderItem').css({"min-height": height_content});
                target.find('.sliderItem').css({"max-height": height_content});
            } else {
                target.find('.sliderItem').css({"min-height": height_content});
                target.find('.sliderItem').css({"max-height": height_content});
            }
            target.css({"max-height": height_content});
            target.siblings('.sliderShowcase').css({"max-height": height_content});
        }
        jQuery(this).css('background-image', 'url("' + bg_url + '")').promise().done(function () {
            mpwem_loader_remove(jQuery(this));
        });
        // }
    });
}
function mpwem_resize_bg_image_area(target, bg_url) {
    let tmpImg = new Image();
    tmpImg.src = bg_url;
    jQuery(tmpImg).one('load', function () {
        let imgWidth = tmpImg.width;
        let imgHeight = tmpImg.height;
        let height = target.outerWidth() * imgHeight / imgWidth;
        target.css({"min-height": height});
    });
}
(function ($) {
    let bg_image_load = false;
    $(document).ready(function () {
        $('body').find('div.mpwem_style [data-bg-image]').each(function () {
            mpwem_loader($(this));
        });
        // Apply classic placeholder shimmer on slider frames until images resolve.
        $('.mpwem_slider_area.is-loading.mpwem_style').each(function () {
            mpwem_loader_placeholder($(this));
        });
        $(window).on('load', function () {
            load_initial();
            setTimeout(mpwem_mark_slider_areas_ready, 80);
        });
        if (!bg_image_load) {
            load_initial();
            $(document).scroll(function () {
                load_initial();
            });
        }
        // Never leave the slider skeleton stuck if image init is delayed.
        setTimeout(mpwem_mark_slider_areas_ready, 2800);
    });
    $(document).on('click', 'div.mpwem_style [data-href]', function () {
        let href = mpwem_safe_href($(this).attr('data-href'));
        if (href) {
            let blank = $(this).data('blank');
            if (blank) {
                window.open(href, '_blank');
            } else {
                window.location.href = href;
            }
        }
    });
    $(window).on('load , resize', function () {
        $('body').find('div.mpwem_style [data-bg-image]:visible').each(function () {
            let target = $(this);
            if (target.closest('.sliderAllItem').length === 0) {
                let bg_url = target.data('bg-image');
                if (!bg_url || bg_url.width === 0 || bg_url.width === 'undefined') {
                    bg_url = mpwem_empty_image_url;
                }
                mpwem_resize_bg_image_area(target, bg_url);
            }
        });
        jQuery('body').find('div.mpwem_style .sliderAllItem:visible').each(function () {
            let target = jQuery(this);
            mpwem_slider_resize(target)
        });
    });
    function load_initial() {
        if (!bg_image_load) {
            if (mpwem_load_bg_image()) {
                bg_image_load = true;
                mpwem_loader_placeholder_remove($('.mpwem_style.mpwem_loader_placeholder'));
            }
        }
    }
}(jQuery));
//=============================================================================Safe navigation=================//
/**
 * URL for a [data-href] click, or '' when it is not an http(s) URL. The attribute can come
 * from post content, so a javascript: or data: URL must never be navigated to.
 */
function mpwem_safe_href(href) {
    href = (href === undefined || href === null) ? '' : String(href).trim();
    if (!href) {
        return '';
    }
    try {
        let url = new URL(href, document.baseURI);
        if (url.protocol === 'http:' || url.protocol === 'https:') {
            return url.href;
        }
    } catch (e) {
    }
    return '';
}
//=============================================================================Change icon and text=================//
function mpwem_content_icon_change(currentTarget) {
    let openIcon = currentTarget.data('open-icon');
    let closeIcon = currentTarget.data('close-icon');
    if (openIcon || closeIcon) {
        currentTarget.find('[data-icon]').toggleClass(closeIcon).toggleClass(openIcon);
    }
}
function mpwem_content_text_change(currentTarget) {
    let openText = currentTarget.data('open-text');
    openText = openText ? openText.toString() : '';
    let closeText = currentTarget.data('close-text');
    closeText = closeText ? closeText : '';
    if (openText || closeText) {
        let text = currentTarget.find('[data-text]').text();
        text = text ? text.toString() : ''
        if (text !== openText) {
            currentTarget.find('[data-text]').text(openText);
        } else {
            currentTarget.find('[data-text]').text(closeText);
        }
    }
}
function mpwem_content_class_change(currentTarget) {
    let clsName = currentTarget.data('add-class');
    if (clsName) {
        if (currentTarget.find('[data-class]').length > 0) {
            currentTarget.find('[data-class]').toggleClass(clsName);
        } else {
            currentTarget.toggleClass(clsName);
        }
    }
}
function mpwem_content_input_value_change(currentTarget) {
    currentTarget.find('[data-value]').each(function () {
        let value = jQuery(this).val();
        if (value) {
            jQuery(this).val('');
        } else {
            jQuery(this).val(jQuery(this).data('value'));
        }
        jQuery(this).trigger('change');
    });
}
function mpwem_all_content_change($this) {
    mpwem_load_bg_image();
    mpwem_content_class_change($this);
    mpwem_content_icon_change($this);
    mpwem_content_text_change($this);
    mpwem_content_input_value_change($this);
}
(function ($) {
    "use strict";
    $(document).on('click', '.mpwem_load_more_text_area [data-read]', function (e) {
        e.stopPropagation();
        let parent = $(this).closest('.mpwem_load_more_text_area');
        let open_text = parent.find('[data-read-open]').html();
        let close_text = parent.find('[data-read-close]').html();
        parent.find('[data-read-close]').html(open_text);
        parent.find('[data-read-open]').html(close_text);
        mpwem_content_text_change($(this));
    });
    $(document).on('click', 'div.mpwem_style [data-all-change]', function () {
        mpwem_all_content_change($(this));
    });
    $(document).on('click', 'div.mpwem_style [data-icon-change]', function () {
        mpwem_content_icon_change($(this));
    });
    $(document).on('click', 'div.mpwem_style [data-text-change]', function () {
        mpwem_content_text_change($(this));
    });
    $(document).on('click', 'div.mpwem_style [data-class-change]', function () {
        mpwem_content_class_change($(this));
    });
    $(document).on('click', 'div.mpwem_style [data-value-change]', function () {
        mpwem_content_input_value_change($(this));
    });
    $(document).on('keyup change', '.mpwem_style [data-input-text]', function () {
        let input_value = $(this).val();
        let input_id = $(this).data('input-text');
        $("[data-input-change='" + input_id + "']").each(function () {
            $(this).text(input_value);
        });
    });
    $(document).on('keyup change', '.mpwem_style [data-target-same-input]', function () {
        let input_value = $(this).val();
        let input_id = $(this).data('target-same-input');
        $("[data-same-input='" + input_id + "']").each(function () {
            $(this).val(input_value);
        });
    });
}(jQuery));
//==============================================================================Input use as select================//
(function ($) {
    "use strict";
    $(document).on("click", "div.mpwem_style .mpwem_input_select .mpwem_input_select_list li", function (e) {
        e.preventDefault();
        let current = $(this);
        let parent = $(this).closest('.mpwem_input_select');
        let value = current.data('value');
        let text = current.html();
        parent.find('.mpwem_input_select_list').slideUp(250);
        if (parent.find('input[type="hidden"]').length > 0) {
            parent.find('input.formControl').val(text);
            parent.find('input[type="hidden"]').val(value).trigger('mpwem_change');
        } else {
            parent.find('input.formControl').val(value).trigger('mpwem_change');
        }
    });
    $(document).on({
        keyup: function () {
            let input = $(this).val().toLowerCase();
            $(this).closest('.mpwem_input_select').find('.mpwem_input_select_list li').each(function () {
                let input_length = input.length;
                $(this).toggle($(this).attr('data-value').toLowerCase().substring(0, input_length) === input);
            });
            $(this).closest('.mpwem_input_select').find('.mpwem_input_select_list').slideDown(200);
        },
        click: function () {
            $('body').find('.mpwem_input_select .mpwem_input_select_list').slideUp(250);
            let input = $(this).val().toLowerCase();
            $(this).closest('.mpwem_input_select').find('.mpwem_input_select_list li').each(function () {
                let data = $(this).attr('data-value').toLowerCase();
                if (!input || input === data) {
                    $(this).slideDown('fast');
                }
            });
            $(this).closest('.mpwem_input_select').find('.mpwem_input_select_list').slideDown(250);
        }
    }, 'div.mpwem_style .mpwem_input_select input.formControl');
}(jQuery));
//============================================================================Sticky================//
function mpwem_sticky_management() {
    if (jQuery('.mpwem_style .mpwem_sticky_area').length > 0) {
        window.onscroll = function () {
            jQuery('.mpwem_style .mpwem_sticky_area').each(function () {
                let current = jQuery(this);
                let target_scroll = current.find('.mpwem_sticky_area');
                let parent = current.closest('.mpwem_sticky_section');
                let target_content = parent.find('.mpwem_sticky_depend_area');
                let scroll_top = jQuery(window).scrollTop();
                let content_top = target_content.offset().top;
                let scroll_height = target_content.innerHeight() - current.innerHeight();
                if (jQuery('body').outerWidth() > 800) {
                    console.log(target_content.innerHeight() + ' - ' + current.innerHeight() + ' = ' + scroll_height);
                    console.log(scroll_top + ' + ' + scroll_height + ' = ' + scroll_top + scroll_height);
                    //console.log(content_top);
                    //console.log(scroll_top+scroll_height);
                    if (scroll_top > content_top + scroll_height - 100) {
                        if (!current.hasClass('stickyFixed')) {
                            current.removeClass('mpSticky').addClass('stickyFixed');
                        }
                    } else if (scroll_top > content_top - 100) {
                        if (!current.hasClass('mpSticky')) {
                            current.addClass('mpSticky').removeClass('stickyFixed');
                        }
                    } else {
                        current.removeClass('mpSticky').removeClass('stickyFixed');
                    }
                } else {
                    current.removeClass('mpSticky').removeClass('stickyFixed');
                }
            });
        };
    }
}
(function ($) {
    "use strict";
    $(document).ready(function () {
        mpwem_sticky_management();
    });
}(jQuery));
//============================================================================Tabs================//
(function ($) {
    "use strict";
    function active_next_tab(parent, targetTab) {
        parent.height(parent.height());
        let tabsContent = parent.find('.tabsContentNext:first');
        let target_tabContent = tabsContent.children('[data-tabs-next="' + targetTab + '"]');
        let index = target_tabContent.index() + 1;
        let num_of_tab = parent.find('.tabListsNext:first').children('[data-tabs-target-next]').length;
        let i = 1;
        for (i; i <= num_of_tab; i++) {
            let target_tab = parent.find('.tabListsNext:first').children('[data-tabs-target-next]:nth-child(' + i + ')');
            if (i <= index) {
                target_tab.addClass('active');
            } else {
                target_tab.removeClass('active');
            }
            if (i === index - 1) {
                mpwem_all_content_change(target_tab);
            }
        }
        if (index < 2 && num_of_tab > index) {
            parent.find('.nextTab_next').slideDown('fast');
            parent.find('.nextTab_prev').slideUp('fast');
        } else if (num_of_tab === index) {
            parent.find('.nextTab_next').slideUp('fast');
            parent.find('.nextTab_prev').slideDown('fast');
        } else {
            parent.find('.nextTab_next').slideDown('fast');
            parent.find('.nextTab_prev').slideDown('fast');
        }
        target_tabContent.slideDown(350);
        tabsContent.children('[data-tabs-next].active').slideUp(350).removeClass('active').promise().done(function () {
            target_tabContent.addClass('active').promise().done(function () {
                mpwem_page_scroll_to(tabsContent);
                parent.height('auto').promise().done(function () {
                    mpwem_load_bg_image();
                    mpwem_sticky_management();
                    mpwem_loader_remove(parent);
                });
            });
        });
    }
    $(document).on('click', '.mpwem_style .tabs_next .nextTab_prev_link', function () {
        let parent = $(this).closest('.tabs_next');
        if (parent.find('[data-tabs-target-next].active').length > 1) {
            parent.find('.nextTab_prev').trigger('click');
        }
    });
    $(document).on('click', '.mpwem_style .tabs_next .nextTab_next', function () {
        let parent = $(this).closest('.tabs_next');
        let target = parent.find('.tabListsNext:first');
        let num_of_tab = target.children('[data-tabs-target-next].active').length + 1;
        let targetTab = target.children('[data-tabs-target-next]:nth-child(' + num_of_tab + ')').data('tabs-target-next');
        active_next_tab(parent, targetTab);
    });
    $(document).on('click', '.mpwem_style .tabs_next .nextTab_prev', function () {
        let parent = $(this).closest('.tabs_next');
        let target = parent.find('.tabListsNext:first');
        let num_of_tab = target.children('[data-tabs-target-next].active').length - 1;
        let targetTab = target.children('[data-tabs-target-next]:nth-child(' + num_of_tab + ')').data('tabs-target-next');
        active_next_tab(parent, targetTab);
    });
    $(document).ready(function () {
        $('.mpwem_style .mpTabs').each(function () {
            let tabLists = $(this).find('.tabLists:first');
            let activeTab = tabLists.find('[data-tabs-target].active');
            let targetTab = activeTab.length > 0 ? activeTab : tabLists.find('[data-tabs-target]').first();
            targetTab.trigger('click');
        });
        $('.mpwem_style .tabs_next').each(function () {
            let parent = $(this);
            if (parent.find('[data-tabs-target-next].active').length < 1) {
                mpwem_loader(parent);
                let tabLists = parent.find('.tabListsNext:first');
                let targetTab = tabLists.find('[data-tabs-target-next]').first().data('tabs-target-next')
                active_next_tab(parent, targetTab);
            }
        });
    });
    $(document).on('click', '.mpwem_style [data-tabs-target]', function () {
        if (!$(this).hasClass('active')) {
            let tabsTarget = $(this).data('tabs-target');
            let parent = $(this).closest('.mpTabs');
            parent.height(parent.height());
            let tabLists = $(this).closest('.tabLists');
            let tabsContent = parent.find('.tabsContent:first');
            tabLists.find('[data-tabs-target].active').each(function () {
                $(this).removeClass('active').promise().done(function () {
                    mpwem_all_content_change($(this))
                });
            });
            $(this).addClass('active').promise().done(function () {
                mpwem_all_content_change($(this))
            });
            tabsContent.children('[data-tabs="' + tabsTarget + '"]').slideDown(350);
            tabsContent.children('[data-tabs].active').slideUp(350).removeClass('active').promise().done(function () {
                tabsContent.children('[data-tabs="' + tabsTarget + '"]').addClass('active').promise().done(function () {
                    //mpwem_loader_remove(tabsContent);
                    mpwem_load_bg_image();
                    parent.height('auto');
                });
            });
        }
    });
}(jQuery));
//======================================================================Collapse=================//
(function ($) {
    "use strict";
    $(document).on('click', '.mpwem_style [data-collapse-target]', function () {
        let currentTarget = $(this);
        let target_id = currentTarget.data('collapse-target');
        let close_id = currentTarget.data('close-target');
        let target = $('[data-collapse="' + target_id + '"]');
        if (target_close(close_id, target_id) && collapse_close_inside(currentTarget) && target_collapse(target, currentTarget)) {
            mpwem_all_content_change(currentTarget);
        }
    });
    $(document).on('change', '.mpwem_style select[data-collapse-target]', function () {
        let currentTarget = $(this);
        let value = currentTarget.val();
        currentTarget.find('option').each(function () {
            if ($(this).attr('data-option-target-multi')) {
                let target_ids = $(this).data('option-target-multi');
                target_ids = target_ids.toString().split(" ");
                target_ids.forEach(function (target_id) {
                    let target = $('[data-collapse="' + target_id + '"]');
                    target.slideUp(350).removeClass('mActive');
                });
            } else {
                let target_id = $(this).data('option-target');
                let target = $('[data-collapse="' + target_id + '"]');
                target.slideUp('fast').removeClass('mActive');
            }
        }).promise().done(function () {
            currentTarget.find('option').each(function () {
                let current_value = $(this).val();
                if (current_value === value) {
                    if ($(this).attr('data-option-target-multi')) {
                        let target_ids = $(this).data('option-target-multi');
                        target_ids = target_ids.toString().split(" ");
                        target_ids.forEach(function (target_id) {
                            let target = $('[data-collapse="' + target_id + '"]');
                            target.slideDown(350).removeClass('mActive');
                        });
                    } else {
                        let target_id = $(this).data('option-target');
                        let target = $('[data-collapse="' + target_id + '"]');
                        target.slideDown(350).removeClass('mActive');
                    }
                }
            });
        });
    });
    function target_close(close_id, target_id) {
        $('body').find('[data-close="' + close_id + '"]:not([data-collapse="' + target_id + '"])').slideUp(250);
        return true;
    }
    function target_collapse(target, $this) {
        if ($this.is('[type="radio"]')) {
            target.slideDown(250);
        } else {
            target.each(function () {
                $(this).slideToggle(250).toggleClass('mActive');
            });
        }
        return true;
    }
    function collapse_close_inside(currentTarget) {
        let parent_target_close = currentTarget.data('collapse-close-inside');
        let $close_inside = $();
        if (typeof parent_target_close === 'string' && parent_target_close) {
            try {
                $close_inside = $(document).find(parent_target_close);
            } catch (e) {
                $close_inside = $();
            }
        }
        if ($close_inside.length) {
            $close_inside.find('[data-collapse]').each(function () {
                if ($(this).hasClass('mActive')) {
                    let collapse_id = $(this).data('collapse');
                    let target_collapse = $('[data-collapse-target="' + collapse_id + '"]');
                    if (collapse_id !== currentTarget.data('collapse-target')) {
                        $(this).slideUp(250).removeClass('mActive');
                        let clsName = target_collapse.data('add-class');
                        if (clsName) {
                            target_collapse.removeClass(clsName);
                        }
                        mpwem_content_text_change(target_collapse);
                        mpwem_content_icon_change(target_collapse);
                    }
                }
            })
        }
        return true;
    }
}(jQuery));
//=====================================================================Group Check box==========//
(function ($) {
    "use strict";
    $(document).on('click', 'div.mpwem_style .groupCheckBox .customCheckboxLabel', function () {
        let parent = $(this).closest('.groupCheckBox');
        let value = '';
        let separator = ',';
        parent.find(' input[type="checkbox"]').each(function () {
            if ($(this).is(":checked")) {
                let currentValue = $(this).attr('data-checked');
                value = value + (value ? separator : '') + currentValue;
            }
        }).promise().done(function () {
            parent.find('input[type="hidden"]').val(value).trigger('change');
        });
    });
    // radio
    $(document).on('click', 'div.mpwem_style [data-radio]', function () {
        let target = $(this).closest('label');
        let value = $(this).attr('data-radio');
        target.find('.customRadio').removeClass('active');
        $(this).addClass('active');
        target.find('input').val(value).trigger('change');
    });
    $(document).on('click', 'div.mpwem_style .checkbox_item', function () {
        let target = $(this);
        let value = '';
        if (target.hasClass('on')) {
            value = 'off';
            target.removeClass('on').addClass('off');
        } else {
            value = 'on';
            target.removeClass('off').addClass('on');
        }
        target.find('input').val(value).trigger('change');
    });
    $(document).on('click', 'div.mpwem_style .groupRadioBox [data-group-radio]', function () {
        let parent = $(this).closest('.groupRadioBox');
        let $this = $(this);
        let value = $this.data('group-radio');
        parent.find('[data-group-radio]').each(function () {
            $(this).removeClass('active');
        }).promise().done(function () {
            $this.addClass('active');
            parent.find('input[type="text"]').val(value);
        });
    });
    //Group radio like checkbox
    $(document).on('click', 'div.mpwem_style .groupRadioCheck [data-radio-check]', function () {
        //e.stopPropagation();
        let parent = $(this).closest('.groupRadioCheck');
        let $this = $(this);
        if (!$this.hasClass('mpActive')) {
            let value = $this.data('radio-check');
            parent.find('.mpActive[data-radio-check]').each(function () {
                $(this).removeClass('mpActive');
                mpwem_all_content_change($(this));
            }).promise().done(function () {
                $this.addClass('mpActive');
                mpwem_all_content_change($this);
                parent.find('input[type="hidden"]').val(value).trigger('change');
            });
        }
    });
}(jQuery));
//=======================================================validation ==============//
function mpwem_check_required(input) {
    if (input.val() !== '') {
        input.removeClass('mpRequired');
        return true;
    } else {
        input.addClass('mpRequired');
        return false;
    }
}
(function ($) {
    "use strict";
    $(document).on('keyup change', '.mpwem_style .number_validation', function () {
        let n = $(this).val();
        $(this).val(n.replace(/\D/g, ''));
        return true;
    });
    $(document).on('keyup change', '.mpwem_style .price_validation', function () {
        let n = $(this).val();
        $(this).val(n.replace(/[^\d.]/g, ''));
        return true;
    });
    $(document).on('keyup change', '.mpwem_style .id_validation', function () {
        let n = $(this).val();
        $(this).val(n.replace(/[^\d_a-zA-Z]/g, ''));
        return true;
    });
    $(document).on('keyup change', '.mpwem_style .name_validation', function () {
        let n = $(this).val();
        $(this).val(n.replace(/[@%'":;&_]/g, ''));
        return true;
    });
}(jQuery));
//==========================================================pagination==========//
function mpwem_pagination_page_management(parent, pagination_page, total_item) {
    let per_page_item = parseInt(parent.find('input[name="pagination_per_page"]').val());
    let total_active_page = Math.floor(total_item / per_page_item) + ((total_item % per_page_item) > 0 ? 1 : 0);
    let page_limit_start = (pagination_page > 2) ? (pagination_page - 2) : 0;
    let page_limit_end = (pagination_page > 2) ? (pagination_page + 2) : 4;
    let limit_dif = total_active_page - pagination_page;
    if (total_active_page > 5 && limit_dif < 3) {
        page_limit_start = page_limit_start - ((limit_dif > 1) ? 1 : 2);
    }
    let total_page = parent.find('[data-pagination]').length;
    for (let i = 0; i < total_page; i++) {
        if (i < total_active_page && i >= page_limit_start && i <= page_limit_end) {
            parent.find('[data-pagination="' + i + '"]').slideDown(200);
        } else {
            parent.find('[data-pagination="' + i + '"]').slideUp(200);
        }
    }
    if (pagination_page > 0) {
        parent.find('.page_prev').removeAttr('disabled');
    } else {
        parent.find('.page_prev').prop('disabled', true);
    }
    if (pagination_page > 2 && total_active_page > 5) {
        parent.find('.ellipse_left').slideDown(200);
    } else {
        parent.find('.ellipse_left').slideUp(200);
    }
    if (pagination_page < total_active_page - 3 && total_active_page > 5) {
        parent.find('.ellipse_right').slideDown(200);
    } else {
        parent.find('.ellipse_right').slideUp(200);
    }
    if (pagination_page < total_active_page - 1) {
        parent.find('.page_next').removeAttr('disabled');
    } else {
        parent.find('.page_next').prop('disabled', true);
    }
    return true;
}
function mpwem_load_more_scroll(parent, pagination_page) {
    let per_page_item = parseInt(parent.find('input[name="pagination_per_page"]').val());
    let start_item = pagination_page > 0 ? pagination_page * per_page_item : 0;
    let target = parent.find('.pagination_item:nth-child(' + (start_item + 1) + ')');
    mpwem_page_scroll_to(target);
}
(function ($) {
    "use strict";
    $(document).on('click', 'div.mpwem_style .pagination_area .page_prev', function (e) {
        e.preventDefault();
        let parent = $(this).closest('.pagination_area');
        let page_no = parseInt(parent.find('.active_pagination').data('pagination')) - 1;
        parent.find('[data-pagination="' + page_no + '"]').trigger('click');
    });
    $(document).on('click', 'div.mpwem_style .pagination_area .page_next', function (e) {
        e.preventDefault();
        let parent = $(this).closest('.pagination_area');
        let page_no = parseInt(parent.find('.active_pagination').data('pagination')) + 1;
        parent.find('[data-pagination="' + page_no + '"]').trigger('click');
    });
    //*************** Pagination Load More ***************//
    $(document).on('click', 'div.mpwem_pagination_area  .pagination_load_more', function () {
        let pagination_page = parseInt($(this).attr('data-load-more')) + 1;
        let parent = $(this).closest('div.mpwem_pagination_area');
        let per_page_item = parseInt(parent.find('input[name="pagination_per_page"]').val());
        let count = 0;
        let end_item = per_page_item * pagination_page + per_page_item;
        $(this).attr('data-load-more', pagination_page).promise().done(function () {
            parent.find('.pagination_item').each(function () {
                if (count < end_item) {
                    $(this).slideDown(250);
                }
                count++;
            });
        }).promise().done(function () {
            lode_more_init(parent);
        }).promise().done(function () {
            mpwem_load_bg_image();
        });
    });
    function lode_more_init(parent) {
        if (parent.find('.pagination_item:hidden').length === 0) {
            parent.find('[data-load-more]').attr('disabled', 'disabled');
        } else {
            parent.find('[data-load-more]').removeAttr('disabled');
        }
    }
}(jQuery));
//==============================================================Modal / Popup==========//
(function ($) {
    "use strict";
    $(document).on('click', '.mpwem_style [data-target-popup]', function () {
        let target = $(this).data('target-popup');
        // Gallery slider popup is handled by the Super Slider module (correct slide index).
        if (target === 'superSlider' || $(this).closest('.superSlider, .post_thumb.is-style-2').length) {
            return;
        }
        $(this).attr('data-active-popup', '');
        $('body').addClass('noScroll').find('[data-popup="' + target + '"]').addClass('in').promise().done(function () {
            mpwem_load_bg_image();
            return true;
        });
    });
    $(document).on('click', 'div.mpPopup  .popup_close', function () {
        $(this).closest('[data-popup]').removeClass('in');
        $('body').removeClass('noScroll').find('[data-active-popup]').removeAttr('data-active-popup');
        return true;
    });
}(jQuery));
//==============================================================Slider=================//
(function ($) {
    "use strict";
    //=================initial call============//
    $('div.mpwem_style .superSlider').each(function () {
        sliderItemActive($(this), 1);
    });
    //==============Slider===================//
    $(document).on('click', 'div.mpwem_style .superSlider [data-slide-target]', function () {
        if (!$(this).hasClass('activeSlide')) {
            let activeItem = $(this).data('slide-target');
            let parent = $(this).closest('.superSlider');
            sliderItemActive(parent, activeItem);
            parent.find('[data-slide-target]').removeClass('activeSlide');
            $(this).addClass('activeSlide');
        }
    });
    $(document).on('click', 'div.mpwem_style .superSlider .iconIndicator', function (e) {
        e.preventDefault();
        e.stopPropagation();
        let parent = $(this).closest('.superSlider');
        let activeItem = parseInt(parent.find('.sliderAllItem').first().find('.sliderItem.activeSlide').data('slide-index'));
        if ($(this).hasClass('nextItem')) {
            ++activeItem;
        } else {
            --activeItem;
        }
        sliderItemActive(parent, activeItem);
    });
    function sliderItemActive(parent, activeItem) {
        let itemLength = parent.find('.sliderAllItem').first().find('[data-slide-index]').length;
        let currentItem = getSliderItem(parent, activeItem);
        let activeCurrent = parseInt(parent.find('.sliderAllItem').first().find('.sliderItem.activeSlide').data('slide-index'));
        let i = 1;
        for (i; i <= itemLength; i++) {
            let target = parent.find('.sliderAllItem').first().find('[data-slide-index="' + i + '"]').first();
            if (i < currentItem && currentItem !== 1) {
                sliderClassControl(target, currentItem, activeCurrent, 'prevSlider', 'nextSlider');
            }
            if (i === currentItem) {
                parent.find('.sliderAllItem').first().find('[data-slide-index="' + currentItem + '"]').removeClass('prevSlider nextSlider').addClass('activeSlide');
            }
            if (i > currentItem && currentItem !== itemLength) {
                sliderClassControl(target, currentItem, activeCurrent, 'nextSlider', 'prevSlider');
            }
            if (i === itemLength && itemLength > 1) {
                if (currentItem === 1) {
                    target = parent.find('.sliderAllItem').first().find('[data-slide-index="' + itemLength + '"]');
                    sliderClassControl(target, currentItem, activeCurrent, 'prevSlider', 'nextSlider');
                }
                if (currentItem === itemLength) {
                    target = parent.find('.sliderAllItem').first().find('[data-slide-index="1"]');
                    sliderClassControl(target, currentItem, activeCurrent, 'nextSlider', 'prevSlider');
                }
            }
        }
    }
    function sliderClassControl(target, currentItem, activeCurrent, add_class, remove_class) {
        if (target.hasClass('activeSlide')) {
            if (currentItem > activeCurrent) {
                target.removeClass('activeSlide').addClass(add_class);
            } else {
                target.removeClass('activeSlide').removeClass(remove_class).addClass(add_class);
            }
        } else if (target.hasClass(remove_class)) {
            target.removeClass(remove_class).delay(600).addClass(add_class);
        } else {
            if (!target.hasClass(add_class)) {
                target.addClass(add_class);
            }
        }
    }
    function getSliderItem(parent, activeItem) {
        let itemLength = parent.find('.sliderAllItem').first().find('[data-slide-index]').length;
        activeItem = activeItem < 1 ? itemLength : activeItem;
        activeItem = activeItem > itemLength ? 1 : activeItem;
        return activeItem;
    }
    //popup — feature image / zoom opens gallery modal (all images as slider)
    $(document).on('click', 'div.mpwem_style .superSlider [data-target-popup], div.mpwem_style .post_thumb.is-style-2 [data-target-popup]', function (e) {
        e.preventDefault();
        e.stopPropagation();
        let target = $(this).data('target-popup');
        let activeItem = parseInt($(this).data('slide-index'), 10) || 1;
        // Style Two zoom control: open modal on the currently visible slide.
        if ($(this).hasClass('mpwem_slider_style2_zoom')) {
            let current = $(this).closest('.superSlider, .mpwem_slider_area').find('.sliderAllItem').first().find('.sliderItem.activeSlide').data('slide-index');
            if (current) {
                activeItem = parseInt(current, 10) || 1;
            }
        } else if ($(this).hasClass('sliderItem')) {
            activeItem = parseInt($(this).data('slide-index'), 10) || 1;
        }
        let $popup = $(this).closest('.superSlider, .post_thumb').find('[data-popup="' + target + '"]').first();
        if (!$popup.length) {
            $popup = $(this).closest('.mpwem_slider_area').find('[data-popup="' + target + '"]').first();
        }
        if (!$popup.length) {
            return;
        }
        $('body').addClass('noScroll');
        $popup.addClass('in').promise().done(function () {
            sliderItemActive($popup, activeItem);
            mpwem_load_bg_image();
        });
    });
    $(document).on('click', '.superSlider .popup_close', function () {
        $(this).closest('[data-popup]').removeClass('in');
        $('body').removeClass('noScroll');
    });
}(jQuery));
