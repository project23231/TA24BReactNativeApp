import { useLayoutEffect, useState } from 'react'

const INTRO_KEY = 'cinema-intro-seen'
const INTRO_DURATION = 1600
const REDUCED_MOTION = '(prefers-reduced-motion: reduce)'

function shouldPlayIntro() {
  if (window.location.search || window.matchMedia(REDUCED_MOTION).matches) return false

  try {
    return sessionStorage.getItem(INTRO_KEY) === null
  } catch {
    return false
  }
}

export default function CinemaIntro({ brandRef }) {
  const [visible, setVisible] = useState(shouldPlayIntro)

  useLayoutEffect(() => {
    if (!visible) return

    const logo = brandRef.current
    const rect = logo.getBoundingClientRect()
    const x = (window.innerWidth - rect.width) / 2 - rect.left
    const y = (window.innerHeight - rect.height) / 2 - rect.top
    const scale = Math.min(7.5, (window.innerWidth - 48) / rect.width, window.innerHeight * 0.34 / rect.height)
    const centered = `translate(${x}px, ${y}px) scale(${scale})`
    const motionPreference = window.matchMedia(REDUCED_MOTION)
    const finish = () => setVisible(false)

    try {
      sessionStorage.setItem(INTRO_KEY, '1')
    } catch {
      // Storage can become unavailable between reading and writing.
    }

    logo.classList.add('brand-introducing')
    const animation = logo.animate([
      { transform: `translate(${x}px, ${y}px) scale(${scale * 1.08})`, opacity: 0, offset: 0, easing: 'cubic-bezier(.16, 1, .3, 1)' },
      { transform: centered, opacity: 1, offset: 0.19 },
      { transform: centered, opacity: 1, offset: 0.54, easing: 'cubic-bezier(.65, 0, .2, 1)' },
      { transform: 'none', opacity: 1, offset: 1 },
    ], { duration: INTRO_DURATION })

    animation.addEventListener('finish', finish)
    motionPreference.addEventListener('change', finish)
    window.addEventListener('resize', finish)
    document.addEventListener('focusin', finish)

    return () => {
      animation.cancel()
      logo.classList.remove('brand-introducing')
      motionPreference.removeEventListener('change', finish)
      window.removeEventListener('resize', finish)
      document.removeEventListener('focusin', finish)
    }
  }, [brandRef, visible])

  return visible
    ? <div className="cinema-intro" aria-hidden="true" onClick={() => setVisible(false)} style={{ '--intro-duration': `${INTRO_DURATION}ms` }} />
    : null
}
