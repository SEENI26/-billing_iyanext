import { ApiError, Button, Field, Notice, Panel, placeErrors } from '@iyanext/ui'
import QRCode from 'qrcode'
import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { api, problemOf, queryClient } from '../api'
import { Brand } from '../App'

export function SignIn() {
  const [needsCode, setNeedsCode] = useState(false)
  const [problem, setProblem] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm({ defaultValues: { email: '', password: '', code: '' } })
  const submit = handleSubmit(async (values) => {
    setProblem(null)
    try {
      const { data } = await api.post('/auth/login', values)
      queryClient.setQueryData(['me'], data.data)
    } catch (e) {
      if (e instanceof ApiError && e.code === 'totp_required') return setNeedsCode(true)
      setProblem(placeErrors(e, setError, ['email', 'password', 'code']))
    }
  })
  return (
    <div className="grid min-h-dvh place-items-center bg-gradient-to-b from-carbon-wash to-desk px-4 py-10">
      <main className="w-full max-w-md">
        <div className="mb-6 flex flex-col items-center gap-5 text-center"><Brand /><h1 className="text-[1.75rem]">Sign in to the console</h1></div>
        <Panel>
          <form onSubmit={submit} noValidate className="space-y-4">
            {problem && <Notice tone="bad">{problem}</Notice>}
            <Field label="Email" error={errors.email?.message}>{(p) => <input {...p} type="email" autoComplete="username" className="control" {...register('email', { required: 'Fill this in' })} />}</Field>
            <Field label="Password" error={errors.password?.message}>{(p) => <input {...p} type="password" autoComplete="current-password" className="control" {...register('password', { required: 'Fill this in' })} />}</Field>
            {needsCode && <Field label="Code from your authenticator app" error={errors.code?.message}>{(p) => <input {...p} autoFocus inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="control figures" {...register('code', { required: 'Enter the 6 digit code' })} />}</Field>}
            <Button type="submit" className="w-full" busy={isSubmitting}>Sign in</Button>
          </form>
        </Panel>
      </main>
    </div>
  )
}

export function Authenticator() {
  const [setup, setSetup] = useState<{ secret: string; image: string } | null>(null)
  const [problem, setProblem] = useState<string | null>(null)
  const [code, setCode] = useState('')
  const [busy, setBusy] = useState(false)
  useEffect(() => {
    let current = true
    api.post('/auth/totp').then(async ({ data }) => {
      const image = await QRCode.toDataURL(data.data.url, { width: 220, margin: 1 })
      if (current) setSetup({ secret: data.data.secret, image })
    }).catch((e) => { if (current) setProblem(problemOf(e)) })
    return () => { current = false }
  }, [])
  const confirm = async () => {
    setBusy(true); setProblem(null)
    try { const { data } = await api.post('/auth/totp/confirm', { code }); queryClient.setQueryData(['me'], data.data) } catch (e) { setProblem(e instanceof ApiError ? e.errors.code?.[0] ?? e.message : problemOf(e)) }
    setBusy(false)
  }
  return (
    <Panel>
      <h1 className="mb-2 text-2xl">Set up your authenticator app</h1>
      <p className="mb-4 text-soft">Scan this with an authenticator app, then enter the code it shows. You will need a code each time you sign in.</p>
      {setup && <><img src={setup.image} alt="QR code for your authenticator app" width={220} height={220} /><p className="my-3">Cannot scan? Enter this key: <span className="figures break-all font-semibold">{setup.secret}</span></p></>}
      <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); void confirm() }}>
        <Field label="Code" error={problem ?? undefined}>{(p) => <input {...p} inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="control figures max-w-40" value={code} onChange={(e) => setCode(e.target.value)} />}</Field>
        <Button type="submit" busy={busy} disabled={!setup || code.length < 6}>Confirm code</Button>
      </form>
    </Panel>
  )
}
