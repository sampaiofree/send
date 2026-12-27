<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('postalCodeLookup', () => {
            const normalize = value => (value ?? '').trim().toUpperCase().normalize('NFD').replace(/\p{M}/gu, '')
            const unavailable = 'Consulta de CEP indisponível. Preencha o endereço manualmente.'
            let path, url, company, form, timer, pending
            let previous = {}

            return {
                message: '',

                init() {
                    path = this.$root.dataset.postalAddress
                    url = this.$root.dataset.postalUrl
                    company = this.$root.hasAttribute('data-postal-company')
                    form = this.$root.closest('form')
                    this.cancel = this.cancel.bind(this)
                    form?.addEventListener('submit', this.cancel, true)
                    this.$watch('brazil', () => {
                        this.cancel()
                        previous = {}
                    })
                    if (company) this.$watch('$wire.savedDataHash', () => { previous = {} })
                },

                destroy() {
                    form?.removeEventListener('submit', this.cancel, true)
                    this.cancel()
                },

                get brazil() {
                    return ['', 'BR', 'BRA', 'BRASIL', 'BRAZIL'].includes(normalize(this.$wire.$get(path)?.country))
                },

                cancel() {
                    clearTimeout(timer)
                    pending?.abort()
                    this.message = ''
                },

                schedule(value) {
                    this.cancel()
                    if (!this.brazil || !/^\d{5}-?\d{3}$/.test(value)) return
                    timer = setTimeout(() => this.lookup(value.replace('-', '')), 300)
                },

                async lookup(code) {
                    if (!this.brazil) return
                    pending = new AbortController()
                    const { signal } = pending
                    this.message = 'Consultando CEP…'
                    try {
                        const response = await fetch(url, {
                            method: 'POST',
                            headers: {
                                Accept: 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            body: JSON.stringify({ postal_code: code }),
                            signal: AbortSignal.any([signal, AbortSignal.timeout(8000)]),
                        })
                        const found = response.ok ? await response.json() : null
                        if (signal.aborted || !this.brazil) return
                        const current = this.$wire.$get(path)
                        if (current?.postal_code?.replace('-', '') !== code) return this.cancel()
                        if (response.status === 404) {
                            this.message = 'CEP não encontrado. Confira o CEP ou preencha o endereço manualmente.'
                        } else if (response.status === 429) {
                            this.message = 'Muitas consultas. Aguarde um pouco ou preencha o endereço manualmente.'
                        } else if (!found?.state || !found.city) {
                            this.message = unavailable
                        } else {
                            this.apply(current, found)
                        }
                    } catch {
                        if (!signal.aborted) this.message = unavailable
                    }
                },

                apply(current, found) {
                    const updates = {}
                    let conflict = false
                    for (const key of ['country', 'state', 'city', 'district', 'street']) {
                        const value = current[key]
                        if (normalize(value) && value !== previous[key]) {
                            if (key === 'country' || normalize(value) === normalize(found[key])) continue
                            // Never pair a different city with the selected UF or mix addresses across cities.
                            if (key === 'state' || key === 'city') {
                                this.message = `CEP de ${found.city}/${found.state}. Mantivemos o endereço informado. Confira os dados.`
                                return
                            }
                            conflict = true
                            continue
                        }
                        if (found[key] || previous[key]) updates[key] = found[key] || null
                    }
                    previous = updates
                    // Apply UF and municipality as one change. Manual UF edits still clear the city.
                    if (Object.keys(updates).length) this.$wire.$set(path, { ...current, ...updates }, company)
                    this.message = conflict ? 'Mantivemos os dados já informados. Confira o endereço.'
                        : !found.street || !found.district ? 'Endereço parcial. Complete os campos que faltam.'
                        : 'Confira o endereço antes de salvar.'
                },
            }
        })
    })
</script>
