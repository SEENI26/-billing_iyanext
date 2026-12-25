import { Button, Field, messageOf, Notice, Panel, placeErrors, useLanguage } from '@iyanext/ui'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { api } from '../api'
import { queryClient } from '../session'
import { Outside } from './Outside'
import { PasswordInput } from './PasswordInput'

export function Login() {
  const { t } = useLanguage()
  const [params] = useSearchParams()
  const [problem, setProblem] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState } = useForm({ defaultValues: { login: '', password: '', remember: false } })

  const submit = handleSubmit(async (values) => {
    setProblem(null)
    try {
      const { data } = await api.post('/auth/login', values)
      queryClient.removeQueries({ queryKey: ['config'] })
      queryClient.setQueryData(['me'], data.data)
    } catch (e) { setProblem(placeErrors(e, setError, ['login', 'password'])) }
  })

  return (
    <Outside>
      <h1 className="mb-6 text-3xl">{t('sign_in')}</h1>
      <Panel>
        <form onSubmit={submit} noValidate className="space-y-4">
          {params.has('email_verified') && <Notice tone="good">{t('email_verified')}</Notice>}
          {params.has('reset') && <Notice tone="good">{t('password_changed')}</Notice>}
          {problem && <Notice tone="bad">{problem}</Notice>}
          <Field label={t('email_or_mobile')} error={formState.errors.login?.message}>{(p) => <input {...p} className="control" autoComplete="username" autoCapitalize="none" autoFocus {...register('login', { required: t('fill_this') })} />}</Field>
          <Field label={t('password')} error={formState.errors.password?.message}>{(p) => <PasswordInput {...p} autoComplete="current-password" {...register('password', { required: t('fill_this') })} />}</Field>
          <div className="flex flex-wrap items-center justify-between gap-x-4">
            <label className="flex min-h-11 items-center gap-2"><input type="checkbox" className="size-5 accent-carbon" {...register('remember')} />{t('stay_signed_in')}</label>
            <Link to="/forgot-password" className="py-2 text-carbon underline underline-offset-4">{t('forgot_password')}</Link>
          </div>
          <Button type="submit" className="w-full" busy={formState.isSubmitting}>{t('sign_in')}</Button>
        </form>
      </Panel>
      <p className="mt-6">{t('new_here')} <Link to="/register" className="font-semibold text-carbon underline underline-offset-4">{t('register_your_business')}</Link></p>
    </Outside>
  )
}

export function ForgotPassword() {
  const { t } = useLanguage()
  const [answer, setAnswer] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState } = useForm({ defaultValues: { email: '' } })
  const submit = handleSubmit(async (values) => {
    try { setAnswer((await api.post('/auth/forgot-password', values)).data.message) } catch (e) { const loose = placeErrors(e, setError, ['email']); if (loose) setError('email', { message: loose }) }
  })
  return (
    <Outside>
      <h1 className="mb-2 text-3xl">{t('forgot_password')}</h1>
      <p className="mb-6 text-soft">{t('forgot_about')}</p>
      <Panel>
        {answer ? <Notice tone="good">{answer}</Notice> : (
          <form onSubmit={submit} noValidate className="space-y-4">
            <Field label={t('email')} error={formState.errors.email?.message}>{(p) => <input {...p} type="email" className="control" autoComplete="email" {...register('email', { required: t('fill_this') })} />}</Field>
            <Button type="submit" className="w-full" busy={formState.isSubmitting}>{t('send_reset_link')}</Button>
          </form>
        )}
      </Panel>
      <p className="mt-6"><Link to="/login" className="text-carbon underline underline-offset-4">{t('back_to_sign_in')}</Link></p>
    </Outside>
  )
}

export function ResetPassword() {
  const { t } = useLanguage()
  const [params] = useSearchParams()
  const go = useNavigate()
  const [problem, setProblem] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState, getValues } = useForm({ defaultValues: { password: '', password_confirmation: '' } })
  const submit = handleSubmit(async (values) => {
    try {
      await api.post('/auth/reset-password', { ...values, token: params.get('token'), email: params.get('email') })
      void go('/login?reset=1')
    } catch (e) { setProblem(placeErrors(e, setError, ['password']) ?? null); if (!formState.errors.password) setProblem((p) => p ?? messageOf(e, t('something_wrong'))) }
  })
  return (
    <Outside>
      <h1 className="mb-6 text-3xl">{t('choose_new_password')}</h1>
      <Panel>
        <form onSubmit={submit} noValidate className="space-y-4">
          {problem && <Notice tone="bad">{problem}</Notice>}
          <Field label={t('new_password')} hint={t('password_hint')} error={formState.errors.password?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password', { required: t('fill_this') })} />}</Field>
          <Field label={t('repeat_password')} error={formState.errors.password_confirmation?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password_confirmation', { validate: (v) => v === getValues('password') || t('passwords_differ') })} />}</Field>
          <Button type="submit" className="w-full" busy={formState.isSubmitting}>{t('save_password')}</Button>
        </form>
      </Panel>
    </Outside>
  )
}
