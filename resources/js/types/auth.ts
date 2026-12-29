export type User = {
    id: number;
    name: string;
    email: string;
    avatar?: string | null;
    email_verified_at: string | null;
};

export type Auth = {
    user: User;
    isAdmin: boolean;
    isHumanResources: boolean;
    isOfficeAdmin: boolean;
    isClusterHead: boolean;
    clusterWorkplaceId: number | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
