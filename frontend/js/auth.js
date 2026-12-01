/* auth.js — login and registration forms (the real checks happen in PHP; this gives instant feedback). */

UI.ready(function () {
  const page = document.body.dataset.page;
  const nameRe = /^[\p{L}][\p{L}\s'-]{1,59}$/u;

  /* ----- Login ----- */
  if (page === 'login') {
    const form = $('#login-form');
    const params = new URLSearchParams(location.search);
    if (params.get('registered')) Validator.showAlert(form, 'Account created! Please log in.', 'success');
    if (params.get('loggedout')) Validator.showAlert(form, 'You have been logged out.', 'success');

    const rules = {
      email: v => !v ? 'Email is required' : (!Validator.isEmail(v) ? 'Please enter a valid email (e.g. student@email.com)' : ''),
      password: v => !v ? 'Password is required' : ''
    };
    Validator.live(form, rules);
    form.addEventListener('submit', async e => {
      e.preventDefault();
      Validator.hideAlert(form);
      if (!Validator.validate(form, rules)) return;
      Validator.busy(form, true);
      try {
        await API.post('auth/login.php', { email: form.email.value.trim(), password: form.password.value });
        const next = params.get('next');
        location.href = /^(pages\/)?[\w-]+\.html(\?[\w=&%.-]*)?$/.test(next || '') ? next : 'index.html';
      } catch (err) {
        Validator.busy(form, false);
        Validator.applyServerErrors(form, err);
      }
    });
  }

  /* ----- Registration ----- */
  if (page === 'register') {
    const form = $('#register-form');
    const rules = {
      first_name: v => !v ? 'First name is required' : (!nameRe.test(v) ? 'Use letters only (2–60 characters)' : ''),
      last_name: v => !v ? 'Last name is required' : (!nameRe.test(v) ? 'Use letters only (2–60 characters)' : ''),
      email: v => !v ? 'Email is required' : (!Validator.isEmail(v) ? 'Please enter a valid email (e.g. student@email.com)' : ''),
      password: v => !v ? 'Password is required' : Validator.passwordProblem(v),
      confirm: (v, f) => !v ? 'Please confirm your password' : (v !== f.password.value ? 'Passwords do not match' : ''),
      phone: v => v && !Validator.isPhone(v) ? 'Invalid phone number (10–15 digits, e.g. +7 701 123 45 67)' : '',
      dob: v => Validator.dateProblem(v, 15)
    };
    Validator.live(form, rules);
    form.addEventListener('submit', async e => {
      e.preventDefault();
      Validator.hideAlert(form);
      if (!Validator.validate(form, rules)) { Validator.showAlert(form, 'Please fix the highlighted fields.'); return; }
      Validator.busy(form, true);
      try {
        await API.post('auth/register.php', {
          first_name: form.first_name.value, last_name: form.last_name.value, email: form.email.value,
          password: form.password.value, confirm: form.confirm.value, phone: form.phone.value, dob: form.dob.value
        });
        location.href = 'login.html?registered=1';
      } catch (err) {
        Validator.busy(form, false);
        Validator.applyServerErrors(form, err);
      }
    });
  }
});
