// Shared by the company profile and the field directive, including nested Filament actions.
function sendRegistrationMasks() {
    const normalize = value => String(value ?? '').trim().toUpperCase().normalize('NFD').replace(/\p{M}/gu, '')
    const isBrazil = value => ['', 'BR', 'BRA', 'BRASIL', 'BRAZIL'].includes(normalize(value))
    const digits = value => value.replace(/\D/g, '')

    // Never truncate a pasted identifier. Leave invalid input editable for inline validation.
    function apply(pattern, value) {
        let formatted = '', i = 0
        for (const char of pattern) {
            if (i === value.length) break
            formatted += char === '0' ? value[i++] : char
        }
        return i === value.length ? formatted : null
    }

    function format(field, value, dependency) {
        if (field === 'tax_id' || field === 'cnpj') {
            const id = value.replace(/[./\s-]/g, '')
            if (field === 'tax_id' && !/^\d*$/.test(id)) return null
            if (!/^[A-Za-z0-9]{0,12}\d{0,2}$/.test(id)) return null
            return apply(dependency === 'individual' ? '000.000.000-00' : '00.000.000/0000-00', id.toUpperCase())
        }
        const brazil = isBrazil(dependency)
        if (field === 'postal_code') {
            if (!brazil) return value
            return /^[\d\s-]*$/.test(value) ? apply('00000-000', digits(value)) : null
        }
        if (field === 'number' && !brazil) {
            return /^[\d().\s-]*$/.test(value) && digits(value).length <= 15 ? digits(value) : null
        }
        if (!/^\+?[\d().\s-]*$/.test(value)) return null
        const explicit = value.startsWith('+55')
        if (field === 'whatsapp' || field === 'phone') {
            if (!explicit && (field === 'whatsapp' || value.startsWith('+') || !brazil)) return value
        } else if (!brazil) {
            return value
        } else if (value.startsWith('+') && !explicit) {
            return null
        }

        const phone = digits(value.replace(/^\+55/, ''))
        const separateDDI = field === 'number' || field === 'company_phone'
        if (explicit && separateDDI && ![10, 11].includes(phone.length)) return null
        const national = apply(phone.length > 10 ? '(00) 00000-0000' : '(00) 0000-0000', phone)
        if (!explicit || separateDDI || national === null) return national
        return national ? '+55 ' + national : '+55'
    }

    function listen(element, formatter, hasSeparators) {
        const controller = new AbortController()
        const { signal } = controller
        element.addEventListener('beforeinput', event => {
            const input = event.target
            if (event.isComposing || !(input instanceof HTMLInputElement)) return
            const { selectionStart: start, selectionEnd: end, value } = input
            if (event.inputType === 'insertText' && event.data?.length === 1) {
                const candidate = value.slice(0, start) + event.data + value.slice(end)
                if (formatter(input, candidate) === null && formatter(input, value) !== null) event.preventDefault()
            }
            if (start !== end || !hasSeparators(input)) return
            // Backspace and Delete next to a separator should also remove a digit.
            if (event.inputType === 'deleteContentBackward') {
                const left = value.slice(0, start).replace(/[^a-z0-9]+$/i, '')
                if (left.length < start) input.setSelectionRange(Math.max(0, left.length - 1), start)
            } else if (event.inputType === 'deleteContentForward') {
                const skip = value.slice(start).match(/^[^a-z0-9]+/i)?.[0].length
                if (skip) input.setSelectionRange(start, start + skip + 1)
            }
        }, { signal })

        // Capture before wire:model, keeping the caret in place during edits in the middle.
        element.addEventListener('input', event => {
            const input = event.target
            if (event.isComposing || !(input instanceof HTMLInputElement)) return
            const formatted = formatter(input, input.value)
            if (formatted == null || formatted === input.value) return
            const tail = input.value.slice(input.selectionStart).replace(/[^a-z0-9]/gi, '').length
            input.value = formatted
            let index = formatted.length, remaining = tail
            while (index && remaining) {
                if (/[a-z0-9]/i.test(formatted[--index])) remaining--
            }
            input.setSelectionRange(index, index)
        }, { capture: true, signal })
        return () => controller.abort()
    }

    return { normalize, isBrazil, digits, apply, format, listen }
}

document.addEventListener('alpine:init', () => {
    const masks = sendRegistrationMasks()
    Alpine.directive('registration-mask', (input, { expression: path }, { evaluate, effect, cleanup }) => {
        const wire = evaluate('$wire')
        const field = input.dataset.registrationMask
        const original = field === 'tax_id' ? wire.$get(path) : null
        const dependency = () => input.dataset.maskDependency ? wire.$get(input.dataset.maskDependency) : null
        const format = (_, value) => masks.format(field, value, dependency())
        const hasSeparators = () => {
            if (field === 'tax_id' || field === 'cnpj') return true
            if (input.value.startsWith('+') || field === 'whatsapp') return input.value.startsWith('+55')
            return masks.isBrazil(dependency())
        }
        cleanup(masks.listen(input, format, hasSeparators))

        // Re-render only this field when its row or country changes. Do not dirty Livewire on load.
        effect(() => {
            const value = String(wire.$get(path) ?? '')
            const selected = dependency()
            const brazil = masks.isBrazil(selected)
            // Existing alphanumeric CNPJs still get their separators. New entries stay numeric.
            const display = value === original && selected === 'company' ? 'cnpj' : field
            const formatted = masks.format(display, value, selected)
            Alpine.nextTick(() => {
                if (!input.isConnected || selected !== dependency() || value !== String(wire.$get(path) ?? '')) return
                if (field === 'postal_code') {
                    input.placeholder = brazil ? '00000-000' : ''
                    input.inputMode = brazil ? 'numeric' : 'text'
                } else if (field === 'number' || field === 'phone') {
                    input.placeholder = brazil ? '(00) 00000-0000' : ''
                }
                if (input.value !== (formatted ?? value)) input.value = formatted ?? value
            })
        })
    })
})
