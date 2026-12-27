function setupCompanyMasks(wire, states, registrations) {
    const form = wire.$el.querySelector('form[wire\\:submit="save"]')
    const { normalize, isBrazil, digits, apply, format: sharedFormat, listen } = sendRegistrationMasks()
    const codes = Object.keys(states)
    let country, brazil, state

    function format(field, value) {
        if (field === 'state_registration') {
            const id = value.toUpperCase()
            if (!/^P?[\d./-]*$/.test(id)) return null
            if (!state) return id
            const rural = id.startsWith('P')
            const number = digits(id)
            const pattern = registrations[state].find(mask =>
                mask.startsWith('P') === rural && digits(mask).length >= number.length)
            if (!pattern) return null
            if (rural && !number) return 'P'
            return apply(pattern, number)
        }
        if (field === 'tax_id') return sharedFormat('cnpj', value)
        if (field === 'phone') return sharedFormat('company_phone', value, country)
        if (field === 'postal_code') return sharedFormat('postal_code', value, country)
    }

    // Display stored values without modifying Livewire's saved-data hash.
    function refresh() {
        const { state: region, postal_code } = wire.data.address ?? {}
        country = wire.data.address?.country
        brazil = isBrazil(country)
        const uf = normalize(region)
        state = brazil && codes.find(code => uf === code || uf === normalize(states[code]))
        for (const input of form.querySelectorAll('[data-company-mask]')) {
            const field = input.dataset.companyMask
            const value = (field === 'postal_code' ? postal_code : wire.data[field]) ?? ''
            if (field === 'state_registration') {
                input.placeholder = registrations[state]?.[0] ?? ''
                input.inputMode = state && state !== 'SP' ? 'numeric' : 'text'
            } else if (field === 'postal_code') {
                input.placeholder = brazil ? '00000-000' : ''
                input.inputMode = brazil ? 'numeric' : 'text'
            } else if (field === 'phone') {
                input.placeholder = brazil ? '(00) 00000-0000' : ''
            }
            input.value = format(field, String(value)) ?? value
        }
    }

    listen(form, (input, value) => format(input.dataset.companyMask, value), input => {
        const field = input.dataset.companyMask
        return field === 'tax_id' || (field && brazil && (field !== 'state_registration' || state))
    })

    wire.$watch('data.address.state', refresh)
    wire.$watch('data.address.country', refresh)
    wire.$hook('morphed', () => Alpine.nextTick(refresh))
    Alpine.nextTick(refresh)
}
