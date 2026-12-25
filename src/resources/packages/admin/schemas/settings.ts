import { z } from 'zod';

export const settingsSchema = z.object( {
	erase_phrase: z.string(),
	has_pixabay_key: z.boolean().default( false ),
} );

export type SettingsSchema = z.infer< typeof settingsSchema >;
