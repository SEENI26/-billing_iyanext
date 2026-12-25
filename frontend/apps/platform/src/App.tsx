import { ApiError, LoadError, Loading } from '@iyanext/ui'
import { LogOut, Menu, X } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Navigate, NavLink, Route, Routes, useLocation } from 'react-router'
import { api, queryClient, useMe } from './api'
import { AuditLog } from './screens/AuditLog'
import { Authenticator, SignIn } from './screens/SignIn'
import { Business } from './screens/Business'
import { Businesses } from './screens/Businesses'
import { Industries } from './screens/Industries'
import { Modules } from './screens/Modules'
import { Overview } from './screens/Overview'
import { Plans } from './screens/Plans'
import { Support, SupportSession } from './screens/Support'

const LINKS = [['/', 'Overview'], ['/businesses', 'Businesses'], ['/plans', 'Plans'], ['/industries', 'Industries'], ['/modules', 'Modules and fields'], ['/audit', 'Audit log'], ['/support', 'Support access']] as const

export function App() {
  const me = useMe()
  const [open, setOpen] = useState(false)
  const { pathname } = useLocation()
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])

  if (me.isPending) return <div className="p-6"><Loading /></div>
  if (me.error instanceof ApiError && me.error.status === 401) return <SignIn />
  if (!me.data) return <div className="mx-auto max-w-lg p-6"><LoadError error={me.error} onRetry={() => void me.refetch()} /></div>
  if (me.data.must_set_totp) return <div className="mx-auto max-w-lg px-4 py-10"><Authenticator /></div>

  const signOut = async () => { await api.post('/auth/logout').catch(() => undefined); queryClient.clear(); location.assign('/') }
  return (
    <>
      <header className="sticky top-0 z-30 bg-ink text-white">
        <div className="mx-auto flex max-w-7xl flex-wrap items-center gap-x-6 px-4 sm:px-8">
          <p className="py-3 text-lg font-bold [font-stretch:80%]">Iyanext console</p>
          <button type="button" className="ml-auto rounded-control p-2.5 focus-visible:outline-white lg:hidden" aria-label="Menu" aria-expanded={open} onClick={() => setOpen(!open)}>{open ? <X /> : <Menu />}</button>
          <nav aria-label="Console" className={`${open ? 'flex' : 'hidden'} w-full flex-col pb-3 lg:flex lg:w-auto lg:flex-1 lg:flex-row lg:items-center lg:pb-0`}>
            {LINKS.map(([to, name]) => <NavLink key={to} to={to} onClick={() => setOpen(false)} end={to === '/'} className={({ isActive }) => `flex min-h-11 items-center border-white px-2.5 focus-visible:outline-white lg:min-h-14 lg:border-b-3 ${isActive ? 'font-semibold underline underline-offset-4 lg:no-underline' : 'text-white/80 hover:text-white lg:border-transparent'}`}>{name}</NavLink>)}
            <button type="button" onClick={() => void signOut()} className="flex min-h-11 items-center gap-2 px-2.5 text-white/80 hover:text-white focus-visible:outline-white lg:ml-auto"><LogOut size={18} />Sign out</button>
          </nav>
        </div>
      </header>
      <main className="mx-auto max-w-7xl px-4 py-6 sm:px-8 sm:py-8">
        <Routes>
          <Route path="/" element={<Overview />} />
          <Route path="/businesses" element={<Businesses />} />
          <Route path="/businesses/:id" element={<Business />} />
          <Route path="/plans" element={<Plans />} />
          <Route path="/industries" element={<Industries />} />
          <Route path="/modules" element={<Modules />} />
          <Route path="/audit" element={<AuditLog />} />
          <Route path="/support" element={<Support />} />
          <Route path="/support/:id" element={<SupportSession />} />
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </main>
    </>
  )
}
