import AuthPortal from '@/Components/AuthPortal';

export default function PasswordReset({ token = '', email = '' }) {
    return (
        <AuthPortal
            initialMode={token ? 'reset' : 'forgot'}
            resetToken={token}
            resetEmail={email}
        />
    );
}
