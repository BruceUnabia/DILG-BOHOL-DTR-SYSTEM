export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type FlashToast = {
    requestUrl?: string;
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};
