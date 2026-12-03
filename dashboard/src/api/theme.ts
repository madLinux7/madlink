import client from './client'
import type { ApiEnvelope, GradientPreset, ThemePreset } from '@/types'

export async function getThemes(): Promise<ThemePreset[]> {
  const res = await client.get<ApiEnvelope<ThemePreset[]>>('/themes')
  return res.data.data
}

export async function getGradients(): Promise<GradientPreset[]> {
  const res = await client.get<ApiEnvelope<GradientPreset[]>>('/gradients')
  return res.data.data
}
