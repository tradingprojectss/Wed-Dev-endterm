/* validation.js — reusable form validation helpers.
   Each form defines a "rules" object: { fieldName: (value, form, input) => 'error message' | '' } */

const Validator = (function () {
  const isEmail = v => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v);

  function isPhone(v) {
    if (!/^\+?[0-9\s()-]+$/.test(v)) return false;
    const digits = v.replace(/\D/g, '').length;
    return digits >= 10 && digits <= 15;
  }

  // Returns '' when the password is OK, otherwise a message
  function passwordProblem(pw) {
    if (pw.length < 8) return 'Password must be at least 8 characters long';
    if (!/[A-Za-z]/.test(pw) || !/[0-9]/.test(pw)) return 'Password must contain letters and digits';
    return '';
  }

  // Returns '' for an empty or valid date (YYYY-MM-DD), otherwise a message
  function dateProblem(v, minAge) {
    if (!v) return '';
    const d = new Date(v + 'T00:00:00');
    if (isNaN(d.getTime())) return 'Please enter a valid date';
    const now = new Date();
    if (d > now) return 'Date cannot be in the future';
    if (d.getFullYear() < 1920) return 'Please enter a realistic date';
    if (minAge) {
      const cutoff = new Date(now.getFullYear() - minAge, now.getMonth(), now.getDate());
      if (d > cutoff) return 'You must be at least ' + minAge + ' years old';
    }
    return '';
  }

  function setError(input, msg) {
    const field = input.closest('.field');
    if (!field) return;
    let el = field.querySelector('.error');
    if (!el) {
      el = document.createElement('small');
      el.className = 'error';
      el.setAttribute('role', 'alert');
      field.appendChild(el);
    }
    el.textContent = '⚠ ' + msg;
    field.classList.add('has-error');
    input.setAttribute('aria-invalid', 'true');
  }

  function clearError(input) {
    const field = input.closest('.field');
    if (!field) return;
    const el = field.querySelector('.error');
    if (el) el.remove();
    field.classList.remove('has-error');
    input.removeAttribute('aria-invalid');
  }

  function valueOf(input) {
    if (input.type === 'checkbox') return input.checked;
    if (input.type === 'password') return input.value;      // do not trim passwords
    if (input.type === 'file') return input.files && input.files[0] ? input.files[0] : null;
    return input.value.trim();
  }

  function checkField(form, rules, name) {
    const input = form.elements[name];
    if (!input || !rules[name]) return true;
    const msg = rules[name](valueOf(input), form, input);
    if (msg) { setError(input, msg); return false; }
    clearError(input);
    return true;
  }

  // Validate every field in `rules`; focus the first invalid one.
  function validate(form, rules) {
    let ok = true, first = null;
    Object.keys(rules).forEach(name => {
      if (!checkField(form, rules, name)) {
        ok = false;
        if (!first) first = form.elements[name];
      }
    });
    if (first) first.focus();
    return ok;
  }

  // Re-check a field when the user leaves it / changes it (after the first failed submit)
  function live(form, rules) {
    const handler = e => {
      const name = e.target.name;
      const field = e.target.closest('.field');
      if (name && rules[name] && field && (field.classList.contains('has-error') || e.type === 'focusout')) {
        checkField(form, rules, name);
      }
    };
    form.addEventListener('input', handler);
    form.addEventListener('change', handler);
    form.addEventListener('focusout', handler);
  }

  function showAlert(form, msg, type) {
    let box = form.querySelector('.form-alert');
    if (!box) {
      box = document.createElement('div');
      box.className = 'form-alert';
      box.setAttribute('role', 'alert');
      form.prepend(box);
    }
    box.className = 'form-alert alert alert-' + (type || 'error');
    box.textContent = msg;
  }

  function hideAlert(form) {
    const box = form.querySelector('.form-alert');
    if (box) box.remove();
  }

  // Show the errors returned by the PHP server ({fields: {name: message}}) next to the matching inputs
  function applyServerErrors(form, err) {
    hideAlert(form);
    let focused = false;
    Object.keys(err.fields || {}).forEach(name => {
      const input = form.elements[name];
      if (input && (input.type || (input[0] && input[0].type))) {
        setError(input.type ? input : input[0], err.fields[name]);
        if (!focused && input.focus) { input.focus(); focused = true; }
      }
    });
    showAlert(form, err.message || 'Something went wrong. Please try again.');
  }

  // Disable the submit button while a request is running (prevents double submits)
  function busy(form, on) {
    const btn = form.querySelector('[type=submit]');
    if (!btn) return;
    if (on) { btn.dataset.label = btn.textContent; btn.textContent = 'Please wait…'; btn.disabled = true; }
    else { btn.textContent = btn.dataset.label || btn.textContent; btn.disabled = false; }
  }

  return { isEmail, isPhone, passwordProblem, dateProblem, setError, clearError, validate, live, showAlert, hideAlert, applyServerErrors, busy };
})();
