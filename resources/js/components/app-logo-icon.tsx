import { LogoMark } from '@/components/velocity/logo';

/** The Velocity mark (used by the sign-in and settings screens). */
export default function AppLogoIcon({ className = '' }: { className?: string }) {
    return <LogoMark className={className} />;
}
