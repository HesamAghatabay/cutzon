const TOKEN_KEY = 'cutzone_token'

export class ApiError extends Error {
  constructor (message, status, data) {
    super(message)
    this.status = status
    this.data = data
  }
}

export function getToken () {
  return localStorage.getItem(TOKEN_KEY)
}

export function setToken (token) {
  if (token) localStorage.setItem(TOKEN_KEY, token)
  else localStorage.removeItem(TOKEN_KEY)
}

async function request (method, path, { params, body } = {}) {
  const url = new URL('/api' + path, window.location.origin)

  if (params) {
    Object.entries(params).forEach(([key, value]) => {
      if (value !== null && value !== undefined && value !== '') url.searchParams.set(key, value)
    })
  }

  const headers = { Accept: 'application/json' }
  const token = getToken()
  if (token) headers.Authorization = `Bearer ${token}`
  if (body) headers['Content-Type'] = 'application/json'

  let response
  try {
    response = await fetch(url, { method, headers, body: body ? JSON.stringify(body) : undefined })
  } catch (error) {
    throw new ApiError('ارتباط با سرور برقرار نشد. اینترنت یا سرور را بررسی کنید.', 0, null)
  }

  const data = await response.json().catch(() => null)

  if (!response.ok) {
    if (response.status === 401 && token) {
      window.dispatchEvent(new Event('cutzone:unauthorized'))
    }

    const firstValidationError = data?.errors ? Object.values(data.errors)[0]?.[0] : null
    throw new ApiError(firstValidationError || data?.message || 'خطایی رخ داد.', response.status, data)
  }

  return data
}

export const api = {
  get: (path, params) => request('GET', path, { params }),
  post: (path, body) => request('POST', path, { body: body ?? {} })
}
