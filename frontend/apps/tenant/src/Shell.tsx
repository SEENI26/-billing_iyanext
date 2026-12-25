import { Avatar, Button, Dialog, Icon, type MenuEntry, Notice, useLanguage, useToast } from '@iyanext/ui'
import { useMutation } from '@tanstack/react-query'
import { ArrowLeftRight, LogOut, Menu, X } from 'lucide-react'
import { type ReactNode, useEffect, useRef, useState } from 'react'
import { Link, NavLink, useLocation } from 'react-router'
import { api } from './api'
import { LanguageSwitch } from './LanguageSwitch'
import { TabLinks } from './records'
import { screenRegistry, visibleMenu } from './screenRegistry'
import { BusinessList } from './screens/ChooseBusiness'
import { signOut, useApp, useMe } from './session'
import { Logo as Iyanext } from './screens/sign-in/Logo'

export function Logo({ size = 'size-10' }: { size?: string }) {
  const { config } = useApp()
  return config.business.has_logo ? <img src={`/api/v1/settings/images/logo?v=${config.version}`} alt="" className={`${size} shrink-0 rounded-[10px] object-contain`} /> : null
}

function Business({ size }: { size: string }) {
  const { config } = useApp()
  return <>{config.business.has_logo ? <Logo size={size} /> : <Avatar name={config.business.name} className={size} />}<span className="min-w-0 break-words text-lg font-bold leading-tight text-heading [font-stretch:85%]">{config.business.name}</span></>
}

const pathOf = (entry: MenuEntry) => screenRegistry[entry.screen]!.path
const link = ({ isActive }: { isActive: boolean }) => `flex min-h-11 items-center gap-3 rounded-control px-3 py-2 transition-colors lg:min-h-10 lg:py-1.5 ${isActive ? 'bg-carbon-wash font-semibold text-carbon' : 'hover:bg-desk'}`

export function Shell({ children }: { children: ReactNode }) {
  const { t, label, language } = useLanguage()
  const { config } = useApp()
  const me = useMe().data!
  const { pathname } = useLocation()
  const [open, setOpen] = useState(false)
  const [choosing, setChoosing] = useState(false)
  const opener = useRef<HTMLButtonElement>(null)
  const closer = useRef<HTMLButtonElement>(null)
  const pages = useRef<HTMLElement>(null)
  useEffect(() => { setOpen(false); window.scrollTo(0, 0) }, [pathname])
  // On a short screen the page being looked at may stand below the edge of the menu.
  useEffect(() => { const [box, now] = [pages.current, pages.current?.querySelector<HTMLElement>('[aria-current]')]; if (box && now) box.scrollTop = Math.max(0, now.offsetTop + now.offsetHeight + 12 - box.clientHeight) }, [pathname])
  useEffect(() => {
    if (!open || choosing) return
    closer.current?.focus()
    const leave = (e: KeyboardEvent) => { if (e.key === 'Escape') close() }
    document.addEventListener('keydown', leave)
    return () => document.removeEventListener('keydown', leave)
  }, [open, choosing])
  const close = () => { setOpen(false); requestAnimationFrame(() => opener.current?.focus()) }

  const menu = visibleMenu(config.menu)
  const settings = menu.filter((m) => m.group === 'settings')
  const work = menu.filter((m) => m.group !== 'settings')
  const inSettings = settings.length > 0 && pathname.startsWith('/settings')
  // On a phone the open menu covers the page, so what is behind it must be out of reach too.
  const behind = open ? 'max-lg:invisible' : ''

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[17rem_1fr]">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-control focus:bg-white focus:p-3">{t('skip_to_content')}</a>
      <header className={`sticky top-0 z-30 flex items-center justify-between gap-3 border-b border-rule bg-white/95 px-4 py-2 backdrop-blur-sm lg:hidden ${behind}`}>
        <div className="flex min-w-0 items-center gap-2.5"><Business size="size-9" /></div>
        <Link to="/account" aria-label={t('my_account')} className="grid size-11 shrink-0 place-items-center rounded-full"><Avatar name={me.name} className="size-9 !rounded-full" /></Link>
      </header>

      {/* A tap on the page already open changes no address, so close on the tap itself too. */}
      <div id="menu" onClick={(e) => { if ((e.target as Element).closest('a')) setOpen(false) }} className={`${open ? 'fixed inset-0 z-40 flex' : 'hidden'} flex-col border-rule bg-white lg:sticky lg:inset-auto lg:top-0 lg:z-auto lg:flex lg:h-dvh lg:border-r`}>
        <div className="flex items-center justify-between gap-3 px-5 pb-2 pt-4">
          <Iyanext className="w-32" />
          <button ref={closer} type="button" onClick={close} aria-label={t('close')} className="-mr-2 rounded-control p-2.5 text-soft hover:bg-desk lg:hidden"><X /></button>
        </div>
        <div className={`mx-3 rounded-control bg-desk p-3 ${me.can_switch_business ? '' : 'max-lg:hidden'}`}>
          <div className="flex items-center gap-3"><Business size="size-10" /></div>
          {me.can_switch_business && <button type="button" onClick={() => setChoosing(true)} className="mt-1.5 flex min-h-11 w-full items-center gap-2.5 rounded-control px-2 font-medium text-carbon hover:bg-white lg:min-h-10"><ArrowLeftRight size={18} strokeWidth={1.75} aria-hidden className="shrink-0" />{t('change_business')}</button>}
        </div>
        <nav ref={pages} aria-label={t('menu')} className="relative min-h-0 flex-1 overflow-y-auto px-3 py-3">
          <NavLink to="/" end className={link}><Icon name="home" />{t('home')}</NavLink>
          {[...new Set(work.map((m) => m.group))].map((group) => (
            <div key={group} className="mt-3">
              <p className="px-3 pb-0.5 text-[0.94rem] text-soft">{t(`group_${group}`)}</p>
              {work.filter((m) => m.group === group).map((m) => <NavLink key={m.screen} to={pathOf(m)} className={link}><Icon name={m.icon} />{label(m)}</NavLink>)}
            </div>
          ))}
          {settings.length > 0 && (
            <div className="mt-3 border-t border-rule pt-3">
              <Link to={pathOf(settings[0]!)} className={link({ isActive: false }) + (inSettings ? ' font-semibold' : '')}><Icon name="settings" />{t('group_settings')}</Link>
              {inSettings && <div className="ml-[1.35rem] border-l border-rule pl-2">{settings.map((m) => <NavLink key={m.screen} to={pathOf(m)} className={link}>{label(m)}</NavLink>)}</div>}
            </div>
          )}
        </nav>
        <div className="border-t border-rule p-3">
          <LanguageSwitch signedIn pill />
          <div className="mt-2 flex items-center gap-1">
            <NavLink to="/account" className={(state) => `${link(state)} min-w-0 flex-1 !px-2`}><Avatar name={me.name} className="size-9 !rounded-full" /><span className="min-w-0"><span className="block truncate font-medium leading-tight">{me.name}</span><span className="block text-[0.9rem] font-normal leading-tight text-soft">{t('my_account')}</span></span></NavLink>
            <button type="button" onClick={() => void signOut()} aria-label={t('sign_out')} title={t('sign_out')} className="grid size-11 shrink-0 place-items-center rounded-control text-soft hover:bg-bad-wash hover:text-bad"><LogOut size={20} strokeWidth={1.75} /></button>
          </div>
        </div>
      </div>

      {/* Over the page, so that whoever thinks better of it finds a half-filled form as they left it. */}
      <Dialog open={choosing} onClose={() => setChoosing(false)} title={t('choose_business')}><BusinessList current={me.business?.public_code} onStay={() => setChoosing(false)} /></Dialog>

      <main id="main" tabIndex={-1} className={`min-w-0 px-4 pb-[calc(var(--bar)+2rem)] pt-5 outline-none sm:px-8 sm:pt-8 ${behind}`}>
        <div className="mx-auto max-w-6xl">
          {inSettings && settings.length > 1 && <div className="lg:hidden"><TabLinks label={t('group_settings')} tabs={settings.map((m) => ({ to: pathOf(m), label: label(m) }))} /></div>}
          {children}
        </div>
      </main>

      <nav aria-label={t('shortcuts')} className={`bottom-bar fixed inset-x-0 bottom-0 z-30 flex border-t border-rule bg-white/95 px-1 pb-[env(safe-area-inset-bottom)] backdrop-blur-sm lg:hidden ${behind}`}>
        {[{ to: '/', icon: 'home', name: t('home') }, ...work.slice(0, 3).map((m) => ({ to: pathOf(m), icon: m.icon, name: label(m) }))].map(({ to, icon, name }) => <NavLink key={to} to={to} end={to === '/'} className={({ isActive }) => `${bar} ${language === 'ta' ? 'max-sm:nth-4:hidden' : ''} ${isActive ? 'font-semibold text-carbon' : 'text-soft'}`}><Icon name={icon} size={22} /><span className="max-w-full truncate">{name}</span></NavLink>)}
        <button ref={opener} type="button" onClick={() => setOpen(true)} aria-expanded={open} aria-controls="menu" className={`${bar} text-soft`}><Menu size={22} strokeWidth={1.75} aria-hidden /><span className="max-w-full truncate">{t('menu')}</span></button>
      </nav>
    </div>
  )
}
// Each takes the room its own word needs. Tamil words are long, so on a phone its bar leaves one entry to the menu.
const bar = 'flex min-h-[4.25rem] min-w-0 flex-auto flex-col items-center justify-center gap-0.5 px-0.5 text-[0.85rem] leading-tight'

export function Reminders() {
  const { t, date } = useLanguage()
  const { config } = useApp()
  const me = useMe().data!
  const toast = useToast()
  const resend = useMutation({ mutationFn: () => api.post('/auth/resend-verification'), onSuccess: () => toast.show(t('verification_sent')), onError: (e) => toast.show(e.message, 'bad') })
  const { status, ends_on, ends_soon } = config.business
  const ends = status === 'trial' || ends_soon ? ends_on : null

  if (me.email_verified && !ends) return null
  return (
    <div className="mb-6 space-y-2">
      {ends && <Notice tone={ends_soon ? 'warn' : undefined}>{t(status === 'trial' ? 'trial_until' : 'subscription_until', { date: date(ends) })}</Notice>}
      {!me.email_verified && <Notice tone="warn" action={<Button look="plain" busy={resend.isPending} onClick={() => resend.mutate()}>{t('send_again')}</Button>}>{t('verify_email', { email: me.email ?? '' })}</Notice>}
    </div>
  )
}
