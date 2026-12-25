import { ApiError, Avatar, LoadError, Loading } from '@iyanext/ui'
import { Building2, ClipboardList, Factory, Layers3, LifeBuoy, LogOut, Menu, PanelsTopLeft, ScrollText, SlidersHorizontal, X } from 'lucide-react'
import { type ComponentType, useEffect, useRef, useState } from 'react'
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

/** What a phone keeps at the thumb. The rest is in the menu. */
const SHORTCUTS: Link[] = [['/', 'Overview', PanelsTopLeft], ['/businesses', 'Businesses', Building2], ['/plans', 'Plans', ClipboardList], ['/support', 'Support', LifeBuoy]]
const bar = 'flex min-h-[4.25rem] min-w-0 flex-auto flex-col items-center justify-center gap-0.5 px-0.5 text-[0.85rem] leading-tight'

export function App() {
  const me = useMe()
  const [open, setOpen] = useState(false)
  const opener = useRef<HTMLButtonElement>(null)
  const closer = useRef<HTMLButtonElement>(null)
  const { pathname } = useLocation()
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])
  const close = () => { setOpen(false); requestAnimationFrame(() => opener.current?.focus()) }
  useEffect(() => {
    if (!open) return
    closer.current?.focus()
    const leave = (e: KeyboardEvent) => { if (e.key === 'Escape') close() }
    document.addEventListener('keydown', leave)
    return () => document.removeEventListener('keydown', leave)
  }, [open])

  if (me.isPending) return <div className="p-6"><Loading /></div>
  if (me.error instanceof ApiError && me.error.status === 401) return <SignIn />
  if (!me.data) return <div className="mx-auto max-w-lg p-6"><LoadError error={me.error} onRetry={() => void me.refetch()} /></div>
  if (me.data.must_set_totp) return <div className="mx-auto max-w-lg px-4 py-10"><Authenticator /></div>

  const signOut = async () => { await api.post('/auth/logout').catch(() => undefined); queryClient.clear(); location.assign('/') }
  // On a phone the open menu covers the page, so what is behind it must be out of reach too.
  const behind = open ? 'max-lg:invisible' : ''
  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[16.5rem_1fr]">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-control focus:bg-white focus:p-3">Skip to content</a>
      <header className={`sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-rule bg-white/95 px-4 py-2 backdrop-blur-sm lg:hidden ${behind}`}>
        <Brand />
        <Avatar name={me.data.name} className="size-9 !rounded-full" />
      </header>

      {/* A tap on the page already open changes no address, so close on the tap itself too. */}
      <div id="menu" onClick={(e) => { if ((e.target as Element).closest('a')) setOpen(false) }} className={`${open ? 'fixed inset-0 z-40 flex' : 'hidden'} flex-col border-rule bg-white lg:sticky lg:inset-auto lg:top-0 lg:z-auto lg:flex lg:h-dvh lg:border-r`}>
        <div className="flex items-center justify-between gap-3 px-5 pb-2 pt-4 lg:pt-5">
          <Brand />
          <button ref={closer} type="button" onClick={close} aria-label="Close menu" className="-mr-2 rounded-control p-2.5 text-soft hover:bg-desk lg:hidden"><X /></button>
        </div>
        <nav aria-label="Console" className="min-h-0 flex-1 overflow-y-auto px-3 pb-2 pt-4">
          {GROUPS.map(([group, links]) => (
            <div key={group} className="mt-4 first:mt-0">
              <p className="px-3 pb-1 text-[0.9rem] text-soft">{group}</p>
              {links.map(([to, name, Icon]) => (
                <NavLink key={to} to={to} end={to === '/'}
                  className={({ isActive }) => `flex min-h-11 items-center gap-3 rounded-control px-3 transition-colors ${isActive ? 'bg-carbon font-semibold text-white shadow-[0_8px_18px_-10px_rgb(36_84_214/0.8)]' : 'hover:bg-carbon-wash hover:text-carbon'}`}>
                  <Icon size={20} strokeWidth={1.75} aria-hidden />{name}
                </NavLink>
              ))}
            </div>
          ))}
        </nav>
        <div className="flex items-center gap-3 border-t border-rule p-3 pl-5">
          <Avatar name={me.data.name} className="size-9 !rounded-full" />
          <div className="min-w-0 flex-1"><p className="truncate font-medium leading-tight">{me.data.name}</p><p className="truncate text-[0.9rem] leading-tight text-soft">{me.data.email}</p></div>
          <button type="button" onClick={() => void signOut()} aria-label="Sign out" title="Sign out" className="grid size-11 shrink-0 place-items-center rounded-control text-soft hover:bg-bad-wash hover:text-bad"><LogOut size={20} strokeWidth={1.75} /></button>
        </div>
      </div>

      <main id="main" tabIndex={-1} className={`min-w-0 px-4 pb-[calc(var(--bar)+2rem)] pt-5 outline-none sm:px-8 sm:pt-8 ${behind}`}>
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

      <nav aria-label="Shortcuts" className={`bottom-bar fixed inset-x-0 bottom-0 z-30 flex border-t border-rule bg-white/95 px-1 pb-[env(safe-area-inset-bottom)] backdrop-blur-sm lg:hidden ${behind}`}>
        {SHORTCUTS.map(([to, name, Icon]) => <NavLink key={to} to={to} end={to === '/'} className={({ isActive }) => `${bar} ${isActive ? 'font-semibold text-carbon' : 'text-soft'}`}><Icon size={22} strokeWidth={1.75} aria-hidden /><span className="max-w-full truncate">{name}</span></NavLink>)}
        <button ref={opener} type="button" onClick={() => setOpen(true)} aria-expanded={open} aria-controls="menu" className={`${bar} text-soft`}><Menu size={22} strokeWidth={1.75} aria-hidden /><span>Menu</span></button>
      </nav>
    </div>
  )
}

/** The IYANEXT eagle, with the console named under it, so nobody takes it for a business's own app. */
export const Brand = () => (
  <p className="flex items-center gap-2.5 leading-none">
    <img src="/brand/eagle.svg" alt="" width={38} height={38} className="shrink-0" />
    <span><span className="block text-xl font-bold leading-tight text-heading [font-stretch:85%]">Iyanext</span><span className="block text-[0.9rem] leading-tight text-soft">Platform console</span></span>
  </p>
)
