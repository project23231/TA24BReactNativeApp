import { useRef } from 'react'
import CinemaIntro from './components/CinemaIntro'
import MoviesPage from './pages/MoviesPage'
import MovieDetailsPage from './pages/MovieDetailsPage'
import SchedulePage from './pages/SchedulePage'
import CheckoutPage from './pages/CheckoutPage'
import './cinema.css'

export default function App() {
  const brandRef = useRef(null)
  const path = window.location.pathname.replace(/\/$/, '') || '/'
  const schedule = path === '/schedule'
  const movieId = path.match(/^\/movies\/(\d{1,9})$/)?.[1]
  const screeningId = path.match(/^\/screenings\/(\d{1,9})\/checkout$/)?.[1]
  const page = schedule ? <SchedulePage />
    : screeningId ? <CheckoutPage key={screeningId} id={screeningId} />
      : movieId ? <MovieDetailsPage key={movieId} id={movieId} />
        : path === '/' ? <MoviesPage />
          : <section><h1>Page not found<span>.</span></h1><a className="button" href="/">Back to movies</a></section>
  return (
    <>
      <header className="site-header"><a ref={brandRef} className="brand" href="/" aria-label="Apollo Kino home">apollo<span>kino</span><i aria-hidden="true">●</i></a><nav aria-label="Main navigation"><a href="/" aria-current={path === '/' || movieId ? 'page' : undefined}>Movies</a><a href="/schedule" aria-current={schedule || screeningId ? 'page' : undefined}>Schedule</a></nav><span className="header-note">Your seat. Your story.</span></header>
      {path === '/' && <CinemaIntro brandRef={brandRef} />}
      <main>{page}</main>
      <footer><span className="brand">apollo<span>kino</span></span><p>A great story starts here.</p><span>Your next escape is on the big screen.</span></footer>
    </>
  )
}
