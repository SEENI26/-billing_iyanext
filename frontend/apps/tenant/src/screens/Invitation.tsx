import { Button, Field, type Language, Loading, messageOf, type Named, Notice, placeErrors, setLanguage, useLanguage } from '@iyanext/ui'
import { useQuery } from '@tanstack/react-query'
import { ArrowRight, LoaderCircle, Lock } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useLocation } from 'react-router'
import { api } from '../api'
import { PasswordInput } from './PasswordInput'
import { SignInFrame } from './sign-in/SignInFrame'

interface Preview { business: string; name: string; email: string; role: Named | null; language: Language; has_account: boolean }

const link = 'font-semibold text-carbon underline-offset-4 hover:underline'

/** Where the emailed link leads. Its secret stands after the #, which browsers send to no server; it goes only in the body of a request. */
export function Invitation() {
  const { t, named } = useLanguage()
  const token = useLocation().hash.slice(1)
  const [joined, setJoined] = useState(false)
  const [problem, setProblem] = useState<string | null>(null)
  const invitation = useQuery({ queryKey: ['invitation', token], queryFn: () => api.post<{ data: Preview }>('/auth/invitations/check', { token }).then((r) => r.data.data), staleTime: Infinity, retry: false })
  const { register, handleSubmit, setError, getValues, formState: { errors, isSubmitting } } = useForm({ defaultValues: { password: '', password_confirmation: '' } })
  const about = invitation.data
  const theirs = about?.language
  useEffect(() => { if (theirs) void setLanguage(theirs) }, [theirs])

  const submit = handleSubmit(async (values) => {
    setProblem(null)
    try {
      const { data } = await api.post<{ signed_in: boolean }>('/auth/invitations/accept', { token, ...values })
      // A fresh page: someone else may have been signed in here until now.
      if (data.signed_in) location.assign('/')
      else setJoined(true)
    } catch (e) { setProblem(placeErrors(e, setError, ['password'])) }
  })

  const toSignIn = <Link to="/login" className={link}>{t('back_to_sign_in')}</Link>
  if (invitation.isPending) return <SignInFrame title={t('invitation')}><Loading /></SignInFrame>
  if (!about) return <SignInFrame title={t('invitation')} foot={toSignIn}><Notice tone="bad">{messageOf(invitation.error, t('something_wrong'))}</Notice></SignInFrame>
  if (joined) return <SignInFrame title={t('join_business', { business: about.business })} foot={toSignIn}><Notice tone="good">{t('joined_starts_later')}</Notice></SignInFrame>
  return (
    <SignInFrame title={t('join_business', { business: about.business })} about={about.role ? t('joining_as', { role: named(about.role) }) : undefined}>
      <form onSubmit={submit} noValidate className="space-y-4">
        {problem && <Notice tone="bad">{problem}</Notice>}
        <p className="break-words">{t(about.has_account ? 'invitation_has_account' : 'invitation_choose_password', { email: about.email })}</p>
        <input type="hidden" autoComplete="username" value={about.email} readOnly />
        <Field label={t('password')} hint={about.has_account ? undefined : t('password_hint')} error={errors.password?.message}>{(p) => <div className="with-icon"><Lock size={22} aria-hidden /><PasswordInput {...p} autoComplete={about.has_account ? 'current-password' : 'new-password'} {...register('password', { required: t('fill_this') })} /></div>}</Field>
        {!about.has_account && <Field label={t('repeat_password')} error={errors.password_confirmation?.message}>{(p) => <div className="with-icon"><Lock size={22} aria-hidden /><PasswordInput {...p} autoComplete="new-password" {...register('password_confirmation', { validate: (v) => v === getValues('password') || t('passwords_differ') })} /></div>}</Field>}
        <Button type="submit" className="group min-h-[52px] w-full text-lg" busy={isSubmitting}>
          {t('join_button')}{isSubmitting ? <LoaderCircle size={20} aria-hidden className="animate-spin" /> : <ArrowRight size={20} aria-hidden className="transition-transform group-hover:translate-x-1" />}
        </Button>
        {about.has_account && <p className="text-center"><Link to="/forgot-password" className={link}>{t('forgot_password')}</Link></p>}
      </form>
    </SignInFrame>
  )
}
