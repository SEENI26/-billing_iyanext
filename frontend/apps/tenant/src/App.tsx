import { ApiError, currentLanguage, LoadError, Loading, setLanguage } from '@iyanext/ui'
import { Suspense, useEffect } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router'
import { Account } from './screens/Account'
import { Blocked } from './screens/Blocked'
import { ChangePassword } from './screens/ChangePassword'
import { ChooseBusiness } from './screens/ChooseBusiness'
import { Home } from './screens/Home'
import { Invitation } from './screens/Invitation'
import { ForgotPassword, Login, ResetPassword } from './screens/Login'
import { Register } from './screens/Register'
import { screenRegistry, visibleMenu } from './screenRegistry'
import { stayIn, useConfig, useMe } from './session'
import { Shell } from './Shell'

export function App() {
  const me = useMe()
  const { pathname } = useLocation()

  useEffect(() => { if (me.data && me.data.language !== currentLanguage()) void setLanguage(me.data.language) }, [me.data])
  if (me.data) stayIn(me.data)

  // Whoever is signed in, the link is for the person it was sent to.
  if (pathname === '/invitation') return <Invitation />
  if (me.isPending) return <div className="p-6"><Loading /></div>
  if (me.data?.must_choose_business || (me.error instanceof ApiError && me.error.code === 'choose_business')) return <ChooseBusiness />
  if (me.error instanceof ApiError && me.error.status === 403) return <Blocked message={me.error.message} />
  if (me.error instanceof ApiError && me.error.status === 401) {
    return (
      <Routes>
        <Route path="/register" element={<Register />} />
        <Route path="/forgot-password" element={<ForgotPassword />} />
        <Route path="/reset-password" element={<ResetPassword />} />
        <Route path="/login" element={<Login />} />
        <Route path="*" element={<Navigate to="/login" replace />} />
      </Routes>
    )
  }
  if (!me.data) return <div className="mx-auto max-w-lg p-6"><LoadError error={me.error} onRetry={() => void me.refetch()} /></div>
  if (me.data.must_change_password) return <ChangePassword forced />
  if (['/login', '/register', '/forgot-password'].includes(pathname)) return <Navigate to="/" replace />
  return <Inside />
}

function Inside() {
  const config = useConfig()
  if (config.isPending) return <div className="p-6"><Loading /></div>
  if (!config.data) return <div className="mx-auto max-w-lg p-6"><LoadError error={config.error} onRetry={() => void config.refetch()} /></div>

  return (
    <Shell>
      <Suspense fallback={<Loading />}>
        <Routes>
          <Route path="/" element={<Home />} />
          <Route path="/account" element={<Account />} />
          {visibleMenu(config.data.menu).map(({ screen }) => {
            const { path, nested, component: Screen } = screenRegistry[screen]!
            return <Route key={path} path={nested ? `${path}/*` : path} element={<Screen />} />
          })}
          <Route path="*" element={<Navigate to="/" replace />} />
        </Routes>
      </Suspense>
    </Shell>
  )
}
