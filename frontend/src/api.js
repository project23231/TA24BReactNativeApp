export async function getJson(path, signal) {
  const response = await fetch(`/api${path}`, { signal, headers: { Accept: 'application/json' } })
  if (!response.ok) {
    if (response.status === 409) {
      const body = await response.json().catch(() => null)
      throw new Error(body?.message || 'This selection is no longer available.')
    }
    throw new Error(response.status === 422
      ? 'Please check your selection and try again.'
      : response.status === 404
        ? 'We could not find what you were looking for.'
        : 'Cinema data is unavailable. Please try again in a moment.')
  }
  return response.json()
}

export async function purchaseTickets(screeningId, order) {
  const response = await fetch(`/api/screenings/${screeningId}/bookings`, {
    method: 'POST',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
    body: JSON.stringify(order),
  })

  if (!response.ok) {
    const body = await response.json().catch(() => null)
    const message = [409, 422].includes(response.status) ? body?.message : null
    throw Object.assign(new Error(message || 'Could not confirm the purchase. Please try again.'), {
      status: response.status,
    })
  }

  return response.json()
}
