import { ApiError, LoadError, Loading } from '@iyanext/ui'
import { Building2, ClipboardList, Factory, Layers3, LifeBuoy, LogOut, Menu, PanelsTopLeft, ScrollText, SlidersHorizontal, X } from 'lucide-react'
import { type ComponentType, useEffect, useState } from 'react'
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
import { Settings } from './screens/Settings'
import { Setup } from './screens/Setup'
import { Support, SupportSession } from './screens/Support'

type Link = [to: string, name: string, Icon: ComponentType<{ size?: number; strokeWidth?: number; 'aria-hidden'?: boolean }>]
/** The console in three groups: what is running, how it is set up, and what was done. */
const GROUPS: [name: string, links: Link[]][] = [
  ['Running', [['/', 'Overview', PanelsTopLeft], ['/businesses', 'Businesses', Building2], ['/support', 'Support access', LifeBuoy]]],
  ['Set-up', [['/plans', 'Plans', ClipboardList], ['/industries', 'Industries', Factory], ['/modules', 'Modules and fields', Layers3], ['/settings', 'Settings', SlidersHorizontal]]],
  ['Records', [['/audit', 'Audit log', ScrollText]]],
]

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
  const initials = me.data.name.split(/\s+/).slice(0, 2).map((w) => w[0]?.toUpperCase() ?? '').join('')
  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[248px_1fr]">
      {/* Phone: a bar with the brand and a menu button. Desk: the rail. */}
      <header className="sticky top-0 z-30 flex items-center gap-3 bg-ink px-4 text-white lg:hidden">
        <Brand />
        <button type="button" className="ml-auto rounded-control p-2.5 focus-visible:outline-white" aria-label="Menu" aria-expanded={open} onClick={() => setOpen(!open)}>{open ? <X /> : <Menu />}</button>
      </header>
      {open && <button type="button" aria-label="Close menu" className="fixed inset-0 z-30 bg-ink/40 lg:hidden" onClick={() => setOpen(false)} />}
      <aside className={`${open ? 'translate-x-0' : '-translate-x-full'} fixed inset-y-0 left-0 z-40 flex w-72 max-w-[85vw] flex-col bg-ink text-white transition-transform motion-reduce:transition-none lg:sticky lg:top-0 lg:h-dvh lg:w-auto lg:translate-x-0`}>
        <div className="hidden px-5 lg:block"><Brand /></div>
        <div className="flex items-center justify-between px-4 pt-3 lg:hidden"><span className="text-white/70">Menu</span><button type="button" className="rounded-control p-2.5 focus-visible:outline-white" aria-label="Close menu" onClick={() => setOpen(false)}><X /></button></div>
        <nav aria-label="Console" className="flex-1 overflow-y-auto px-3 pb-4 pt-2 lg:pt-1">
          {GROUPS.map(([group, links]) => (
            <div key={group} className="mt-4 first:mt-0">
              <p className="px-3 pb-1 text-[0.82rem] font-medium text-white/50">{group}</p>
              {links.map(([to, name, Icon]) => (
                <NavLink key={to} to={to} end={to === '/'} onClick={() => setOpen(false)}
                  className={({ isActive }) => `relative flex min-h-11 items-center gap-3 rounded-control px-3 font-medium focus-visible:outline-white ${isActive ? 'bg-white/[0.12] text-white before:absolute before:inset-y-2 before:-left-3 before:w-[3px] before:rounded-r before:bg-yellow' : 'text-white/75 hover:bg-white/[0.07] hover:text-white'}`}>
                  <Icon size={19} strokeWidth={1.75} aria-hidden />{name}
                </NavLink>
              ))}
            </div>
          ))}
        </nav>
        <div className="border-t border-white/10 p-3">
          <div className="flex items-center gap-3 px-2 py-2">
            <span aria-hidden className="grid size-9 shrink-0 place-items-center rounded-full bg-carbon-wash text-[0.95rem] font-bold text-carbon">{initials}</span>
            <div className="min-w-0"><p className="truncate font-medium leading-tight">{me.data.name}</p><p className="truncate text-[0.85rem] text-white/60">{me.data.email}</p></div>
          </div>
          <button type="button" onClick={() => void signOut()} className="flex min-h-11 w-full items-center gap-3 rounded-control px-3 text-white/75 hover:bg-white/[0.07] hover:text-white focus-visible:outline-white"><LogOut size={19} strokeWidth={1.75} aria-hidden />Sign out</button>
        </div>
      </aside>
      <main className="min-w-0 px-4 py-6 sm:px-8 sm:py-8 lg:px-10 lg:py-9">
        <div className="mx-auto max-w-6xl">
          <Routes>
            <Route path="/" element={<Overview />} />
            <Route path="/businesses" element={<Businesses />} />
            <Route path="/businesses/new" element={<Setup />} />
            <Route path="/businesses/:id" element={<Business />} />
            <Route path="/businesses/:id/setup/:step?" element={<Setup />} />
            <Route path="/plans" element={<Plans />} />
            <Route path="/industries" element={<Industries />} />
            <Route path="/modules" element={<Modules />} />
            <Route path="/settings" element={<Settings />} />
            <Route path="/audit" element={<AuditLog />} />
            <Route path="/support" element={<Support />} />
            <Route path="/support/:id" element={<SupportSession />} />
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </div>
      </main>
    </div>
  )
}

/** The IYANEXT eagle, with the console named beside it. */
export const Brand = () => (
  <p className="flex min-h-14 items-center gap-2.5 py-3 text-lg font-bold leading-none [font-stretch:80%] lg:min-h-18">
    <img src="/brand/eagle.svg" alt="" width={34} height={34} className="shrink-0" />
    <span>Iyanext <span className="font-medium text-white/70">console</span></span>
  </p>
)
