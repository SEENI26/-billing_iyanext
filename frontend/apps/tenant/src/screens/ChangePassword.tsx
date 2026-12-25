import { Button, Field, Notice, placeErrors, useLanguage, useToast } from '@iyanext/ui'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { api } from '../api'
import { queryClient, signOut } from '../session'
import { PasswordInput } from './PasswordInput'
import { SignInFrame } from './sign-in/SignInFrame'

export function PasswordForm({ forced }: { forced?: boolean }) {
  const { t } = useLanguage()
  const toast = useToast()
  const [problem, setProblem] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState, getValues, reset } = useForm({ defaultValues: { current_password: '', password: '', password_confirmation: '' } })
  const errors = formState.errors
  const submit = handleSubmit(async (values) => {
    setProblem(null)
    try {
      const { data } = await api.post('/auth/change-password', values)
      reset()
      toast.show(t('password_saved'))
      queryClient.setQueryData(['me'], data.data)
    } catch (e) { setProblem(placeErrors(e, setError, ['current_password', 'password'])) }
  })
  return (
    <form onSubmit={submit} noValidate className={`space-y-4 ${forced ? 'short:space-y-2.5' : 'max-w-md'}`}>
      {problem && <Notice tone="bad">{problem}</Notice>}
      <Field label={t(forced ? 'temporary_password' : 'current_password')} error={errors.current_password?.message}>{(p) => <PasswordInput {...p} autoComplete="current-password" {...register('current_password', { required: t('fill_this') })} />}</Field>
      <Field label={t('new_password')} hint={t('password_hint')} error={errors.password?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password', { required: t('fill_this') })} />}</Field>
      <Field label={t('repeat_password')} error={errors.password_confirmation?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password_confirmation', { validate: (v) => v === getValues('password') || t('passwords_differ') })} />}</Field>
      <Button type="submit" className={forced ? 'min-h-[52px] w-full text-lg' : ''} busy={formState.isSubmitting}>{t('save_password')}</Button>
    </form>
  )
}

export function ChangePassword({ forced }: { forced?: boolean }) {
  const { t } = useLanguage()
  return (
    <SignInFrame title={t('choose_new_password')} about={t('forced_password_about')} foot={<Button look="quiet" onClick={() => void signOut()}>{t('sign_out')}</Button>}>
      <PasswordForm forced={forced} />
    </SignInFrame>
  )
}
