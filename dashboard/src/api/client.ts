import { dashboardBase } from '@/utils/dashboardBase'
import axios from 'axios'
import type { AxiosInstance } from 'axios'

const loginPath = `${dashboardBase}login`

const client: AxiosInstance = axios.create({
  baseURL: '/api/v1',
  headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
  withCredentials: true,
  withXSRFToken: true,
})

client.interceptors.response.use(
  (response) => response,
  (error) => {
    if (
      error.response?.status === 401 &&
      error.config?.url !== '/me' &&
      window.location.pathname !== loginPath
    ) {
      window.location.href = loginPath
    }
    return Promise.reject(error)
  },
)

export default client
