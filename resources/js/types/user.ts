export interface User {
    id: number
    name: string
    username: string
    email: string
    avatar_url: string | null
    bio: string | null
    timezone: string
    timezone_is_default: boolean
    is_admin: boolean
    list_is_public: boolean
    roles: string[]
}

export interface UserProfile {
    id: number
    name: string
    username: string
    avatar_url: string | null
    bio: string | null
    /** Only on your own profile. */
    timezone: string | null
    list_is_public: boolean
    created_at: string
}
