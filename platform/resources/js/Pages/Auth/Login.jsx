import AuthPortal from '@/Components/AuthPortal';

export default function Login({ platformName }) {
    return <AuthPortal platformName={platformName} initialMode="login" />;
}
