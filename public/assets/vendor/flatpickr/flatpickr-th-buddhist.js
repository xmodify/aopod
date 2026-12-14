/**
 * Flatpickr Thai Buddhist Era (พ.ศ.) Plugin & Helper
 * Automatically handles Thai language, Buddhist year (+543), clean AltInput display,
 * and a "วันนี้" (Today) footer button on every calendar instance.
 */
(function (global) {
  'use strict';

  function injectTodayFooterStyles() {
    if (typeof document === 'undefined' || document.getElementById('flatpickr-th-today-style')) return;
    const style = document.createElement('style');
    style.id = 'flatpickr-th-today-style';
    style.textContent = [
      '.fp-today-footer{border-top:1px solid rgba(15,23,42,.08);padding:6px 10px;display:flex;justify-content:center;align-items:center;background:rgba(248,250,252,.75);border-radius:0 0 14px 14px;}',
      '.fp-today-btn{border:0;background:transparent;color:#0284c7;font-size:.82rem;font-weight:700;padding:4px 12px;border-radius:999px;cursor:pointer;display:inline-flex;align-items:center;gap:5px;transition:background .15s ease,color .15s ease;font-family:inherit;}',
      '.fp-today-btn:hover,.fp-today-btn:focus{background:rgba(2,132,199,.1);color:#0369a1;outline:none;}',
      '.fp-today-sub{font-weight:500;color:#64748b;font-size:.75rem;}'
    ].join('');
    document.head.appendChild(style);
  }

  function toHookArray(hook) {
    if (!hook) return [];
    return Array.isArray(hook) ? hook.slice() : [hook];
  }

  function initThaiDatePicker(selector, options) {
    options = options || {};
    injectTodayFooterStyles();

    const thaiLocale = (typeof flatpickr !== 'undefined' && flatpickr.l10ns && flatpickr.l10ns.th) ? flatpickr.l10ns.th : {
      firstDayOfWeek: 0,
      weekdays: {
        shorthand: ['อา', 'จ', 'อ', 'พ', 'พฤ', 'ศ', 'ส'],
        longhand: ['อาทิตย์', 'จันทร์', 'อังคาร', 'พุธ', 'พฤหัสบดี', 'ศุกร์', 'เสาร์']
      },
      months: {
        shorthand: ['ม.ค.', 'ก.พ.', 'มี.ค.', 'เม.ย.', 'พ.ค.', 'มิ.ย.', 'ก.ค.', 'ส.ค.', 'ก.ย.', 'ต.ค.', 'พ.ย.', 'ธ.ค.'],
        longhand: ['มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม']
      }
    };

    function formatThaiShort(date) {
      const m = (thaiLocale && thaiLocale.months && thaiLocale.months.shorthand)
        ? thaiLocale.months.shorthand[date.getMonth()]
        : (date.getMonth() + 1);
      return date.getDate() + ' ' + m + ' ' + (date.getFullYear() + 543);
    }

    function updateYearDisplay(fp) {
      setTimeout(function () {
        if (!fp || !fp.calendarContainer) return;
        const curYearInput = fp.calendarContainer.querySelector('.cur-year');
        if (curYearInput) {
          const beYear = fp.currentYear + 543;
          curYearInput.value = beYear;
        }
      }, 0);
    }

    function attachTodayFooter(fp) {
      if (!fp || !fp.calendarContainer) return;
      if (fp.calendarContainer.querySelector('.fp-today-footer')) return;

      const footer = document.createElement('div');
      footer.className = 'fp-today-footer';

      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'fp-today-btn';
      btn.innerHTML = '<span>วันนี้</span><span class="fp-today-sub">(' + formatThaiShort(new Date()) + ')</span>';
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        const today = new Date();
        fp.setDate(today, true);
        updateYearDisplay(fp);
        fp.close();
      });

      footer.appendChild(btn);
      fp.calendarContainer.appendChild(footer);
    }

    const baseHooks = {
      onReady: function (selectedDates, dateStr, instance) {
        updateYearDisplay(instance);
        attachTodayFooter(instance);
        if (instance.altInput) {
          instance.altInput.classList.add('form-control');
        }
      },
      onOpen: function (selectedDates, dateStr, instance) {
        updateYearDisplay(instance);
        attachTodayFooter(instance);
      },
      onMonthChange: function (selectedDates, dateStr, instance) {
        updateYearDisplay(instance);
      },
      onYearChange: function (selectedDates, dateStr, instance) {
        updateYearDisplay(instance);
      },
      onValueUpdate: function (selectedDates, dateStr, instance) {
        updateYearDisplay(instance);
      }
    };

    const defaultOptions = {
      locale: thaiLocale,
      dateFormat: 'Y-m-d',
      altInput: true,
      altFormat: 'j M Y',
      formatDate: function (date, format, locale) {
        const d = date.getDate();
        const monthIdx = date.getMonth();
        const beYear = date.getFullYear() + 543;

        if (format === 'j M Y') {
          const m = (locale && locale.months && locale.months.shorthand) ? locale.months.shorthand[monthIdx] : (monthIdx + 1);
          return d + ' ' + m + ' ' + beYear;
        }
        if (format === 'd/m/Y') {
          const dStr = String(d).padStart(2, '0');
          const mStr = String(monthIdx + 1).padStart(2, '0');
          return dStr + '/' + mStr + '/' + beYear;
        }
        return flatpickr.formatDate(date, format, locale);
      }
    };

    const config = Object.assign({}, defaultOptions, options);
    Object.keys(baseHooks).forEach(function (hookName) {
      config[hookName] = [baseHooks[hookName]].concat(toHookArray(options[hookName]));
    });

    return flatpickr(selector, config);
  }

  global.initThaiDatePicker = initThaiDatePicker;
})(typeof window !== 'undefined' ? window : this);
