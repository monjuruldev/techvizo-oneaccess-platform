import AuthPortal from '@/Components/AuthPortal';

export default function Register({ platformName }) {
    return <AuthPortal platformName={platformName} initialMode="register" />;
}
