/**
 * Heritage Decks - Contact Form Validation & Delivery Module
 * Sends inquiries to the PHP mail endpoint; success is shown only after
 * the server confirms that the message was accepted by the mail transport.
 */

const CONTACT_ENDPOINT = 'https://heritage-decks.com/api/contact.php';

export class ContactFormManager {
  constructor(i18nManager) {
    this.i18n = i18nManager;
    this.form = document.getElementById('contact-form');
    this.statusBox = document.getElementById('form-status');
  }

  init() {
    if (!this.form) return;
    this.form.setAttribute('novalidate', 'true');
    this.form.setAttribute('action', CONTACT_ENDPOINT);
    this.form.setAttribute('method', 'POST');
    this.bindEvents();
  }

  msg(key, fallback) {
    const value = this.i18n?.getTranslation(`form.${key}`);
    return value || fallback;
  }

  contactMsg(key, fallback) {
    const value = this.i18n?.getTranslation(`contact.${key}`);
    return value || fallback;
  }

  bindEvents() {
    this.form.addEventListener('submit', (event) => {
      event.preventDefault();
      this.handleSubmit();
    });

    this.form.querySelectorAll('input, select, textarea').forEach((input) => {
      input.addEventListener('input', () => {
        if (input.getAttribute('aria-invalid') === 'true') this.validateField(input);
      });
      input.addEventListener('blur', () => this.validateField(input));
    });
  }

  validateField(field) {
    // The honeypot is intentionally excluded from normal validation.
    if (field.name === 'website') return true;

    const errorSpan = document.getElementById(`${field.id}-error`);
    let isValid = true;
    let message = '';
    const value = field.value ? field.value.trim() : '';

    if (field.required) {
      if (field.type === 'checkbox' && !field.checked) {
        isValid = false;
        message = this.msg('errConsent', 'You must accept the privacy policy to submit an inquiry.');
      } else if (field.type !== 'checkbox' && !value) {
        isValid = false;
        message = this.msg('errRequired', 'This field is required.');
      }
    }

    if (isValid && field.type === 'email' && value) {
      const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      if (!emailRegex.test(value)) {
        isValid = false;
        message = this.msg('errEmail', 'Please enter a valid email address.');
      }
    }

    if (isValid && field.type === 'tel' && value) {
      const phoneRegex = /^[+]?[(]?[0-9]{1,4}[)]?[-\s./0-9]{6,15}$/;
      if (!phoneRegex.test(value)) {
        isValid = false;
        message = this.msg('errPhone', 'Please enter a valid telephone number.');
      }
    }

    if (!isValid) {
      field.setAttribute('aria-invalid', 'true');
      if (errorSpan) {
        errorSpan.textContent = message;
        errorSpan.style.display = 'block';
      }
    } else {
      field.removeAttribute('aria-invalid');
      if (errorSpan) {
        errorSpan.textContent = '';
        errorSpan.style.display = 'none';
      }
    }
    return isValid;
  }

  setStatus(type, message) {
    if (!this.statusBox) return;
    this.statusBox.className = `form-status status-${type}`;
    this.statusBox.textContent = message;
    this.statusBox.removeAttribute('aria-hidden');
    if (type !== 'loading') this.statusBox.focus();
  }

  async handleSubmit() {
    const fields = Array.from(this.form.querySelectorAll('input, select, textarea'))
      .filter((field) => field.name !== 'website');
    let firstInvalid = null;

    for (const field of fields) {
      if (!this.validateField(field) && !firstInvalid) firstInvalid = field;
    }

    if (firstInvalid) {
      firstInvalid.focus();
      this.setStatus('error', this.msg('errSummary', 'Please correct the errors in the form before submitting.'));
      return;
    }

    const submitButton = this.form.querySelector('button[type="submit"]');
    const originalButtonContent = submitButton?.innerHTML || '';
    if (submitButton) {
      submitButton.disabled = true;
      submitButton.setAttribute('aria-busy', 'true');
      const sending = this.msg('sending', 'Sending inquiry...');
      submitButton.innerHTML = `<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> <span>${sending}</span>`;
    }

    this.setStatus('loading', this.msg('sending', 'Sending your inquiry securely...'));

    try {
      const body = new URLSearchParams(new FormData(this.form));
      const response = await fetch(CONTACT_ENDPOINT, {
        method: 'POST',
        mode: 'cors',
        credentials: 'omit',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
        body: body.toString()
      });

      let result;
      try {
        result = await response.json();
      } catch {
        throw new Error('The mail server returned an invalid response.');
      }

      if (!response.ok || result.success !== true) {
        throw new Error(result.message || 'The server could not send your inquiry.');
      }

      this.form.reset();
      this.form.querySelectorAll('[aria-invalid="true"]').forEach((field) => field.removeAttribute('aria-invalid'));
      this.form.querySelectorAll('.form-error-msg').forEach((element) => {
        element.textContent = '';
        element.style.display = 'none';
      });
      this.setStatus('success', this.contactMsg('success', 'Thank you. Your inquiry has been sent successfully.'));
    } catch (error) {
      console.error('Heritage Decks contact form delivery error:', error);
      this.setStatus('error', this.contactMsg('errorGeneral', 'We could not send your inquiry. Please try again or contact us by email.'));
    } finally {
      if (submitButton) {
        submitButton.disabled = false;
        submitButton.removeAttribute('aria-busy');
        submitButton.innerHTML = originalButtonContent;
      }
    }
  }
}
