import { Button, Field, messageOf, Notice, placeErrors, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, LoaderCircle, Lock, Mail } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useNavigate, useSearchParams } from 'react-router'
import { api, read } from '../api'
import { queryClient } from '../session'
import { PasswordInput } from './PasswordInput'
import { SignInFrame } from './sign-in/SignInFrame'

const link = 'font-semibold text-carbon underline-offset-4 hover:underline'

interface About { sign_up_open: boolean; support_email: string | null; support_phone: string | null }

export function Login() {
  const { t, language } = useLanguage()
  const [params] = useSearchParams()
  // The server answers in the language of the moment, so its answer goes when the language changes.
  const [problem, setProblem] = useState<{ text: string; language: string } | null>(null)
  const { register, handleSubmit, setError, setFocus, formState } = useForm({ defaultValues: { login: '', password: '', remember: false } })
  const { errors, isSubmitting } = formState

  const submit = handleSubmit(async (values) => {
    setProblem(null)
    try {
      const { data } = await api.post('/auth/login', values)
      queryClient.removeQueries({ queryKey: ['config'] })
      queryClient.setQueryData(['me'], data.data)
    } catch (e) {
      // "Not correct" is about both boxes together, so it stands above them.
      const text = placeErrors(e, setError, ['password'])
      if (text) { setProblem({ text, language }); setFocus('password', { shouldSelect: true }) }
    }
  })

  return (
    <SignInFrame title={t('sign_in_heading')} about={t('sign_in_about')} foot={<SignUp />}>
      <form onSubmit={submit} noValidate className="space-y-4 short:space-y-2.5">
        {params.has('email_verified') && <Notice tone="good">{t('email_verified')}</Notice>}
        {params.has('reset') && <Notice tone="good">{t('password_changed')}</Notice>}
        {problem?.language === language && <Notice tone="bad">{problem.text}</Notice>}
        <Field label={t('email_or_mobile')} error={errors.login && t('login_needed')}>{(p) => <div className="with-icon"><Mail size={22} aria-hidden /><input {...p} className="control" placeholder={t('login_placeholder')} autoComplete="username" autoCapitalize="none" spellCheck={false} autoFocus {...register('login', { required: true })} /></div>}</Field>
        <Field label={t('password')} error={errors.password && (errors.password.message || t('password_needed'))}>{(p) => <div className="with-icon"><Lock size={22} aria-hidden /><PasswordInput {...p} placeholder={t('password_placeholder')} autoComplete="current-password" {...register('password', { required: true })} /></div>}</Field>
        <div className="flex flex-wrap items-center justify-between gap-x-3 text-[0.97rem]">
          <label className="flex min-h-11 items-center gap-2.5"><input type="checkbox" className="size-5 accent-carbon" {...register('remember')} />{t('stay_signed_in')}</label>
          <Link to="/forgot-password" className={`py-2 ${link}`}>{t('forgot_password')}</Link>
        </div>
        <Button type="submit" className="group min-h-[52px] w-full text-lg" busy={isSubmitting}>
          {isSubmitting ? <><LoaderCircle size={20} aria-hidden className="animate-spin" />{t('signing_in')}</> : <>{t('sign_in_button')}<ArrowRight size={20} aria-hidden className="transition-transform group-hover:translate-x-1" /></>}
        </Button>
      </form>
    </SignInFrame>
  )
}

export const useAbout = () => useQuery({ queryKey: ['about'], queryFn: () => read<About>('/about'), retry: false, staleTime: 300_000 })

/** Only the platform decides whether a business may sign itself up. Until the server says it is closed, it is open. */
function SignUp() {
  const { t } = useLanguage()
  const about = useAbout()
  if (about.isPending) return <p aria-hidden>&nbsp;</p>
  if (about.data?.sign_up_open === false) {
    const { support_email: email, support_phone: phone } = about.data
    return (
      <>
        <p>{t('access_by_administrator')}</p>
        {(email || phone) && <p className="mt-1 flex flex-wrap justify-center gap-x-4">{email && <a href={`mailto:${email}`} className={link}>{email}</a>}{phone && <a href={`tel:${phone}`} className={link}>{phone}</a>}</p>}
      </>
    )
  }
  return <p>{t('new_here')} <Link to="/register" className={link}>{t('register_your_business')}</Link></p>
}

export function ForgotPassword() {
  const { t } = useLanguage()
  const [answer, setAnswer] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState } = useForm({ defaultValues: { email: '' } })
  const submit = handleSubmit(async (values) => {
    try { setAnswer((await api.post('/auth/forgot-password', values)).data.message) } catch (e) { const loose = placeErrors(e, setError, ['email']); if (loose) setError('email', { message: loose }) }
  })
  return (
    <SignInFrame title={t('forgot_password')} about={t('forgot_about')} foot={<Link to="/login" className={link}>{t('back_to_sign_in')}</Link>}>
      {answer ? <Notice tone="good">{answer}</Notice> : (
        <form onSubmit={submit} noValidate className="space-y-4">
          <Field label={t('email')} error={formState.errors.email?.message}>{(p) => <div className="with-icon"><Mail size={22} aria-hidden /><input {...p} type="email" className="control" autoComplete="email" {...register('email', { required: t('fill_this') })} /></div>}</Field>
          <Button type="submit" className="min-h-[52px] w-full text-lg" busy={formState.isSubmitting}>{t('send_reset_link')}</Button>
        </form>
      )}
    </SignInFrame>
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
    <SignInFrame title={t('choose_new_password')}>
      <form onSubmit={submit} noValidate className="space-y-4">
        {problem && <Notice tone="bad">{problem}</Notice>}
        <Field label={t('new_password')} hint={t('password_hint')} error={formState.errors.password?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password', { required: t('fill_this') })} />}</Field>
        <Field label={t('repeat_password')} error={formState.errors.password_confirmation?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password_confirmation', { validate: (v) => v === getValues('password') || t('passwords_differ') })} />}</Field>
        <Button type="submit" className="min-h-[52px] w-full text-lg" busy={formState.isSubmitting}>{t('save_password')}</Button>
      </form>
    </SignInFrame>
  )
}
