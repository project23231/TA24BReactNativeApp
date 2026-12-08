import { useState } from 'react'
import { purchaseTickets } from '../api'
import LoadState from '../components/LoadState'
import useApi from '../hooks/useApi'
import { cinemaDay, cinemaTime } from '../time'

const euros = new Intl.NumberFormat('en-IE', { style: 'currency', currency: 'EUR' })
const seatLabel = (seat) => `Row ${seat.row_number}, seat ${seat.seat_number}`

export default function CheckoutPage({ id }) {
  const { data: checkout, loading, error: loadError, retry } = useApi(`/screenings/${id}/checkout`)
  const [selectedIds, setSelectedIds] = useState([])
  const [email, setEmail] = useState('')
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [confirmation, setConfirmation] = useState(null)
  const seats = checkout?.seats ?? []
  const selected = seats.filter((seat) => seat.available && selectedIds.includes(seat.id))
  const screening = confirmation?.screening ?? checkout?.screening
  const total = confirmation?.total_cents ?? (checkout?.price_cents ?? 0) * selected.length

  function toggleSeat(seat) {
    setSelectedIds((ids) => ids.includes(seat.id)
      ? ids.filter((seatId) => seatId !== seat.id)
      : [...ids, seat.id])
  }

  async function submit(event) {
    event.preventDefault()
    if (saving || selected.length === 0) return

    setSaving(true)
    setError('')
    try {
      const booking = await purchaseTickets(id, {
        email,
        seat_ids: selected.map((seat) => seat.id),
        price_cents: checkout.price_cents,
      })
      setConfirmation(booking)
    } catch (failure) {
      setError(failure.name === 'TypeError' ? 'Cannot reach the cinema. Please try again.' : failure.message)
      if (failure.status === 409) {
        setSelectedIds([])
        retry()
      }
    } finally {
      setSaving(false)
    }
  }

  return (
    <section aria-labelledby="checkout-heading">
      <a className="back-link" href="/schedule">← Back to schedule</a>
      <h1 id="checkout-heading">{confirmation ? 'Booking confirmed' : 'Ticket purchase'}<span>.</span></h1>
      <p className="intro">Demo screening and test payment.</p>
      {!confirmation && <LoadState loading={loading} error={loadError} retry={retry} label="Loading seats…" />}
      {error && <p className="notice error" role="alert">{error}</p>}

      {screening && <div className="checkout-screening">
        <h2>{screening.movie.title}</h2>
        <p>{screening.hall.cinema.name} · {screening.hall.cinema.address} · {screening.hall.name}</p>
        <p className="muted"><time dateTime={screening.starts_at}>{cinemaDay(screening.starts_at)} · {cinemaTime(screening.starts_at)}</time> Tallinn time · {screening.format} · {screening.language.toUpperCase()}</p>
      </div>}

      {confirmation ? (
        <div className="notice" role="status">
          <h2>Booking reference {confirmation.reference}</h2>
          <p>{confirmation.seats.map(seatLabel).join(' · ')}</p>
          <p>Total <strong>{euros.format(total / 100)}</strong></p>
          <p>Test payment approved.</p>
        </div>
      ) : checkout && (
        <form className="checkout-form" onSubmit={submit}>
          <fieldset disabled={saving}>
            <legend>Choose your seats</legend>
            <p className="muted">Screen · {euros.format(checkout.price_cents / 100)} per seat</p>
            {!seats.some((seat) => seat.available) && <p>No seats are available for this screening.</p>}
            {[...new Set(seats.map((seat) => seat.row_number))].map((row) => (
              <div className="seat-row" key={row}>
                <span>Row {row}</span>
                <div className="seat-buttons">
                  {seats.filter((seat) => seat.row_number === row).map((seat) => (
                    <button className="seat-button" type="button" key={seat.id}
                      disabled={!seat.available} aria-pressed={selectedIds.includes(seat.id)}
                      aria-label={seat.available ? seatLabel(seat) : `${seatLabel(seat)} (taken)`}
                      onClick={() => toggleSeat(seat)}>{seat.seat_number}</button>
                  ))}
                </div>
              </div>
            ))}
          </fieldset>

          <div className="notice checkout-summary">
            <h2>Order summary</h2>
            <p>{selected.length ? selected.map(seatLabel).join(' · ') : 'Select at least one seat.'}</p>
            <p aria-live="polite">Total <strong>{euros.format(total / 100)}</strong></p>
            <label htmlFor="booking-email">Email address</label>
            <input id="booking-email" type="email" autoComplete="email" required maxLength={254}
              value={email} onChange={(event) => setEmail(event.target.value)} disabled={saving} />
            <p className="muted">We store this email with your booking. No real money is charged.</p>
            <button type="submit" disabled={saving || !selected.length}>
              {saving ? 'Confirming…' : 'Confirm test payment'}
            </button>
          </div>
        </form>
      )}
    </section>
  )
}
