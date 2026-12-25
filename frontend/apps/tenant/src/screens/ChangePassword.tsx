import { Button, Field, Notice, Panel, placeErrors, useLanguage, useToast } from '@iyanext/ui'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { api } from '../api'
import { queryClient, signOut } from '../session'
import { Outside } from './Outside'
import { PasswordInput } from './PasswordInput'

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
    <form onSubmit={submit} noValidate className="max-w-md space-y-4">
      {problem && <Notice tone="bad">{problem}</Notice>}
      <Field label={t(forced ? 'temporary_password' : 'current_password')} error={errors.current_password?.message}>{(p) => <PasswordInput {...p} autoComplete="current-password" {...register('current_password', { required: t('fill_this') })} />}</Field>
      <Field label={t('new_password')} hint={t('password_hint')} error={errors.password?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password', { required: t('fill_this') })} />}</Field>
      <Field label={t('repeat_password')} error={errors.password_confirmation?.message}>{(p) => <PasswordInput {...p} autoComplete="new-password" {...register('password_confirmation', { validate: (v) => v === getValues('password') || t('passwords_differ') })} />}</Field>
      <Button type="submit" busy={formState.isSubmitting}>{t('save_password')}</Button>
    </form>
  )
}

export function ChangePassword({ forced }: { forced?: boolean }) {
  const { t } = useLanguage()
  return (
    <Outside>
      <h1 className="mb-2 text-3xl">{t('choose_new_password')}</h1>
      <p className="mb-6 text-soft">{t('forced_password_about')}</p>
      <Panel><PasswordForm forced={forced} /></Panel>
      <Button look="quiet" className="mt-4" onClick={() => void signOut()}>{t('sign_out')}</Button>
    </Outside>
  )
}
