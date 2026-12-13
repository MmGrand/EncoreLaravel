export const genres = {
  pop: 'Поп', rock: 'Рок', 'hip-hop': 'Хип-хоп', electronic: 'Электроника', indie: 'Инди',
  jazz: 'Джаз', classical: 'Классика', metal: 'Метал', folk: 'Фолк', soundtracks: 'Саундтреки',
} as const

export const themes = { violet: 'Сиреневая', mint: 'Мятная', sunset: 'Закатная', blue: 'Синяя' } as const

export const avatars = {
  vinyl: 'Винил', cassette: 'Кассета', headphones: 'Наушники',
  microphone: 'Микрофон', synth: 'Синтезатор', speaker: 'Колонка',
} as const

export type AvatarKey = keyof typeof avatars
export type ProfileTheme = keyof typeof themes
export type SettingsSection = 'appearance' | 'profile' | 'privacy'

export interface ProfileSettings {
  bio: string | null
  favorite_artist: string | null
  favorite_genres: (keyof typeof genres)[]
  profile_theme: ProfileTheme
  avatar_key: AvatarKey | null
  is_profile_public: boolean
}
