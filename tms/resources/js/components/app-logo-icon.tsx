import { ImgHTMLAttributes } from 'react';

/** Path of the product's logo (Brand::DEFAULT_LOGO, public/images). */
export const DEFAULT_LOGO = '/images/octopus-logo.png';

/** The product's own logo, shown wherever the organisme has no logo of its own. */
export default function AppLogoIcon({ className = '', ...props }: ImgHTMLAttributes<HTMLImageElement>) {
    return <img src={DEFAULT_LOGO} alt="" {...props} className={`object-contain ${className}`} />;
}
