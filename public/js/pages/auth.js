/**
 * @file public/js/pages/auth.js
 * @job Authentication UI (login/register tabs, password visibility, confirm-password validation)
 * @dedicated-to `public/login.php` (`body[data-page="login"]`)
 *
 * Manages:
 * - Switching between the Login (`#login-form`) and Register (`#register-form`) tabs
 * - Show/hide password toggle buttons (`[data-toggle-password]`) with ARIA state updates
 * - Real-time password confirmation matching and form submission validation on `#register-form`
 */

/**
 * Initializes login and registration form controls on `login.php`.
 */
export function initAuth() {
    $('#login-form').on('submit', () => {
        try {
            window.localStorage.removeItem('rigmarket.nav-user-hint');
        } catch {
            // Ignore storage errors.
        }
    });

    const activeClasses = 'text-brand border-b-2 border-brand bg-slate-800';
    const inactiveClasses = 'text-slate-400 hover:text-brand';

    $('#tab-login, #tab-register').on('click', function () {
        const tab = this.id === 'tab-login' ? 'login' : 'register';
        const otherTab = tab === 'login' ? 'register' : 'login';
        $('#' + otherTab + '-form').hide();
        $('#' + tab + '-form').fadeIn();
        $(this).addClass(activeClasses).removeClass(inactiveClasses);
        $('#tab-' + otherTab).removeClass(activeClasses).addClass(inactiveClasses);
    });

    $('[data-toggle-password]').on('click', function () {
        const $btn = $(this);
        const $input = $($btn.attr('data-toggle-password'));
        if (!$input.length) return;
        const showing = $input.attr('type') === 'text';
        $input.attr('type', showing ? 'password' : 'text');
        $btn.attr({
            'aria-label': showing ? 'Show password' : 'Hide password',
            'aria-pressed': showing ? 'false' : 'true',
        });
        $btn.find('i').toggleClass('fa-eye', showing).toggleClass('fa-eye-slash', !showing);
    });

    const $regForm = $('#register-form');
    const $regPassword = $('#reg-password');
    const $regConfirm = $('#reg-confirm-password');
    const $regFeedback = $('#reg-password-feedback');

    if ($regForm.length && $regPassword.length && $regConfirm.length) {
        function checkPasswordMatch() {
            const pwd = String($regPassword.val() ?? '');
            const confirm = String($regConfirm.val() ?? '');

            if (confirm === '') {
                $regFeedback.addClass('hidden').text('');
                $regConfirm.removeClass('border-red-500 border-green-500').addClass('border-slate-600');
                $regConfirm[0].setCustomValidity('');
                return true;
            }

            if (pwd === confirm) {
                $regFeedback.removeClass('hidden text-red-400').addClass('text-green-400').text('Passwords match.');
                $regConfirm.removeClass('border-slate-600 border-red-500').addClass('border-green-500');
                $regConfirm[0].setCustomValidity('');
                return true;
            }

            $regFeedback.removeClass('hidden text-green-400').addClass('text-red-400').text('Passwords do not match.');
            $regConfirm.removeClass('border-slate-600 border-green-500').addClass('border-red-500');
            $regConfirm[0].setCustomValidity('Passwords do not match.');
            return false;
        }

        $regPassword.on('input', checkPasswordMatch);
        $regConfirm.on('input', checkPasswordMatch);
        $regForm.on('submit', function (e) {
            if (!checkPasswordMatch()) {
                e.preventDefault();
                $regConfirm[0].reportValidity();
                $regConfirm.focus();
            }
        });
    }
}
