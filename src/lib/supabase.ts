import { createClient } from '@supabase/supabase-js'

const supabaseUrl = process.env.NEXT_PUBLIC_SUPABASE_URL || 'https://rbnbyodbwcpvpfepfnuk.supabase.co'
const supabaseAnonKey = process.env.NEXT_PUBLIC_SUPABASE_ANON_KEY || 'sb_publishable_VwyOn1NVlLb-gJSUwVzNfA_KHOTRkUs'

export const supabase = createClient(supabaseUrl, supabaseAnonKey)
