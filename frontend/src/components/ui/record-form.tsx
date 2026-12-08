'use client';

import { useState, type FormEvent } from 'react';
import { cn } from '@/lib/utils';
import { apiError } from '@/lib/api';
import { Button } from './button';
import { Input } from './input';

export interface RecordField {
  name: string;
  label: string;
  type?: string;
  value?: string | number | boolean | null;
  required?: boolean;
  min?: number;
  maxLength?: number;
  options?: { id: number | string; name: string }[];
}

export function RecordForm({ title, fields, save, close }: {
  title?: string;
  fields: RecordField[];
  save: (data: FormData) => Promise<unknown>;
  close: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setError('');
    try {
      await save(new FormData(event.currentTarget));
      close();
    } catch (error) {
      setError(apiError(error));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} className={cn("space-y-4", title && "max-w-2xl rounded-lg border bg-card p-4 sm:p-6")}>
      {title && <h1 className="text-xl font-semibold">{title}</h1>}
      <div className="grid gap-3 sm:grid-cols-2">
        {fields.map(({ name, label, type, value, required, min, maxLength, options }) => (
          <label key={name} className="space-y-1 text-sm">
            <span>{label}</span>
            {options ? (
              <select className="h-10 w-full rounded-md border border-input bg-background px-3 focus-visible:outline-ring" name={name} required={required}
                defaultValue={String(value ?? '')}>
                <option value="">Chọn {label.toLowerCase()}</option>
                {options.map((option) => <option key={option.id} value={option.id}>{option.name}</option>)}
              </select>
            ) : type === 'checkbox' ? (
              <input className="ml-2" type="checkbox" name={name} defaultChecked={Boolean(value)} />
            ) : (
              <Input name={name} type={type || 'text'} defaultValue={String(value ?? '')}
                required={required} min={min} maxLength={maxLength} minLength={type === 'password' ? 8 : undefined}
                step={type === 'number' ? 'any' : undefined} />
            )}
          </label>
        ))}
      </div>
      {error && <p role="alert" className="text-sm text-danger">{error}</p>}
      <div className="flex gap-2">
        <Button type="submit" disabled={busy}>Lưu</Button>
        <Button type="button" variant="outline" disabled={busy} onClick={close}>Đóng</Button>
      </div>
    </form>
  );
}
