import { useLanguage } from "../i18n"
import { useEffect, useState } from "react"

import {
  addSurfaceProtection,
  getSurfaceProtections,
  updateSurfaceProtection,
  deleteSurfaceProtection,
  addHeatTreatment,
  getHeatTreatments,
  updateHeatTreatment,
  deleteHeatTreatment,
  addOtherOperation,
  getOtherOperations,
  updateOtherOperation,
  deleteOtherOperation,
  type SurfaceProtection,
  type HeatTreatment,
  type OtherOperation,
  type PriceType,
} from "../services/treatments"

import {
  addCustomer,
  getCustomers,
  updateCustomer,
  deleteCustomer,
  type Customer,
} from "../services/customers"

import {
  getGeneralSettings,
  updateGeneralSettings,
  type GeneralSettings,
} from "../services/settings"
import {
  addMachiningOperation,
  deleteMachiningOperation,
  getMachiningOperations,
  updateMachiningOperation,
  type MachiningOperation,
} from "../services/machiningOperations"

import "./Settings.css"

// ==========================================
// PRAZNA POVRŠINSKA ZAŠTITA
// ==========================================

const emptySurfaceProtection: SurfaceProtection = {
  naziv: "",
  cijena: 0,
  tipCijene: "komad",
  aktivno: true,
  napomena: "",
}

// ==========================================
// PRAZNA TERMIČKA OBRADA
// ==========================================

const emptyHeatTreatment: HeatTreatment = {
  naziv: "",
  cijena: 0,
  tipCijene: "komad",
  aktivno: true,
  napomena: "",
}


// ==========================================
// PRAZAN OSTALI ZAHVAT
// ==========================================

const emptyOtherOperation: OtherOperation = {
  naziv: "",
  cijena: 0,
  tipCijene: "komad",
  aktivno: true,
  napomena: "",
}

const emptyMachiningOperation: MachiningOperation = {
  id: "",
  naziv: "",
  aktivno: true,
  napomena: "",
}

// ==========================================
// PRAZAN KUPAC
// ==========================================

const emptyCustomer: Customer = {
  naziv: "",
  adresa: "",
  postanskiBroj: "",
  grad: "",
  drzava: "",
  aktivan: true,
  napomena: "",
  defaultMarginPercent: null,
  defaultTransportIncluded: null,
}

// ==========================================
// KOMPONENTA
// ==========================================

function Settings() {
  const { t } = useLanguage()
  const [activeView, setActiveView] = useState<"overview" | "calculation" | "customers" | "surface" | "heat" | "other" | "machiningOperations">("overview")

  const [
    surfaceProtections,
    setSurfaceProtections,
  ] = useState<SurfaceProtection[]>([])

  const [
    heatTreatments,
    setHeatTreatments,
  ] = useState<HeatTreatment[]>([])

  const [
    otherOperations,
    setOtherOperations,
  ] = useState<OtherOperation[]>([])

  const [machiningOperations, setMachiningOperations] = useState<MachiningOperation[]>([])
  const [machiningOperationForm, setMachiningOperationForm] = useState<MachiningOperation>(emptyMachiningOperation)
  const [editingMachiningOperationId, setEditingMachiningOperationId] = useState<string | null>(null)
  const [showMachiningOperationForm, setShowMachiningOperationForm] = useState(false)

  const [
    customers,
    setCustomers,
  ] = useState<Customer[]>([])

  const [
    loading,
    setLoading,
  ] = useState(true)

  const [
    generalSettings,
    setGeneralSettings,
  ] = useState<GeneralSettings>({
    transportPricePerKg: 0,
    ensatPricePerPiece: 0,
    defaultMarginPercent: 20,
  })
  const [savedGeneralSettings, setSavedGeneralSettings] = useState<GeneralSettings>({
    transportPricePerKg: 0,
    ensatPricePerPiece: 0,
    defaultMarginPercent: 20,
  })

  const [
    settingsSaving,
    setSettingsSaving,
  ] = useState(false)

  const [
    surfaceForm,
    setSurfaceForm,
  ] = useState<SurfaceProtection>(
    emptySurfaceProtection,
  )

  const [
    heatForm,
    setHeatForm,
  ] = useState<HeatTreatment>(
    emptyHeatTreatment,
  )

  const [
    otherOperationForm,
    setOtherOperationForm,
  ] = useState<OtherOperation>(
    emptyOtherOperation,
  )

  const [
    customerForm,
    setCustomerForm,
  ] = useState<Customer>(
    emptyCustomer,
  )

  const [
    editingSurfaceId,
    setEditingSurfaceId,
  ] = useState<string | null>(null)

  const [
    editingHeatId,
    setEditingHeatId,
  ] = useState<string | null>(null)

  const [
    editingOtherOperationId,
    setEditingOtherOperationId,
  ] = useState<string | null>(null)

  const [
    editingCustomerId,
    setEditingCustomerId,
  ] = useState<string | null>(null)

  const [showCustomerForm, setShowCustomerForm] = useState(false)
  const [showSurfaceForm, setShowSurfaceForm] = useState(false)
  const [showHeatForm, setShowHeatForm] = useState(false)
  const [showOtherOperationForm, setShowOtherOperationForm] = useState(false)

  const [customerSearch, setCustomerSearch] = useState("")
  const [surfaceSearch, setSurfaceSearch] = useState("")
  const [heatSearch, setHeatSearch] = useState("")
  const [otherOperationSearch, setOtherOperationSearch] = useState("")
  const [machiningOperationSearch, setMachiningOperationSearch] = useState("")

  // ==========================================
  // UČITAVANJE
  // ==========================================

  async function loadData() {
    try {
      setLoading(true)

      const [
        surfaceProtectionData,
        heatTreatmentData,
        otherOperationData,
        machiningOperationData,
        customerData,
        generalSettingsData,
      ] = await Promise.all([
        getSurfaceProtections(),
        getHeatTreatments(),
        getOtherOperations(),
        getMachiningOperations(),
        getCustomers(),
        getGeneralSettings(),
      ])

      setSurfaceProtections(
        surfaceProtectionData,
      )

      setHeatTreatments(
        heatTreatmentData,
      )

      setOtherOperations(
        otherOperationData,
      )

      setMachiningOperations(machiningOperationData)

      setCustomers(
        customerData,
      )

      setGeneralSettings(
        generalSettingsData,
      )
      setSavedGeneralSettings(generalSettingsData)
    } catch (error) {
      console.error(
        "Greška pri učitavanju postavki:",
        error,
      )

      alert(
        "Greška pri učitavanju postavki iz baze.",
      )
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    loadData()
  }, [])

  // ==========================================
  // OPĆE KALKULACIJSKE POSTAVKE
  // ==========================================

  async function saveGeneralSettings() {
    try {
      setSettingsSaving(true)

      const saved = await updateGeneralSettings({
        transportPricePerKg:
          Number(
            generalSettings.transportPricePerKg,
          ) || 0,
        ensatPricePerPiece:
          Number(
            generalSettings.ensatPricePerPiece,
          ) || 0,
        defaultMarginPercent: Math.min(200, Math.max(0, Number(generalSettings.defaultMarginPercent) || 0)),
      })

      setGeneralSettings(saved)
      setSavedGeneralSettings(saved)
      setActiveView("overview")

      alert(
        "Postavke kalkulacije su uspješno sačuvane.",
      )
    } catch (error) {
      console.error(
        "Greška pri spremanju općih postavki:",
        error,
      )

      alert(
        "Greška pri spremanju postavki kalkulacije.",
      )
    } finally {
      setSettingsSaving(false)
    }
  }

  // ==========================================
  // POVRŠINSKE ZAŠTITE
  // ==========================================

  function handleSurfaceChange(
    field: keyof SurfaceProtection,
    value: string | number | boolean,
  ) {
    setSurfaceForm(
      (previous) => ({
        ...previous,
        [field]: value,
      }),
    )
  }

  async function saveSurfaceProtection() {
    if (!surfaceForm.naziv.trim()) {
      alert(
        "Unesi naziv površinske zaštite.",
      )

      return
    }

    try {
      if (editingSurfaceId) {
        await updateSurfaceProtection(
          editingSurfaceId,
          {
            naziv:
              surfaceForm.naziv.trim(),

            cijena:
              Number(
                surfaceForm.cijena,
              ) || 0,

            tipCijene:
              surfaceForm.tipCijene,

            aktivno:
              surfaceForm.aktivno,

            napomena:
              surfaceForm.napomena ||
              "",
          },
        )

        alert(
          "Površinska zaštita je uspješno izmijenjena.",
        )
      } else {
        await addSurfaceProtection({
          naziv:
            surfaceForm.naziv.trim(),

          cijena:
            Number(
              surfaceForm.cijena,
            ) || 0,

          tipCijene:
            surfaceForm.tipCijene,

          aktivno:
            surfaceForm.aktivno,

          napomena:
            surfaceForm.napomena ||
            "",
        })

        alert(
          "Površinska zaštita je uspješno dodana.",
        )
      }

      setSurfaceForm(
        emptySurfaceProtection,
      )

      setEditingSurfaceId(
        null,
      )
      setShowSurfaceForm(false)

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri spremanju površinske zaštite:",
        error,
      )

      alert(
        "Greška pri spremanju površinske zaštite.",
      )
    }
  }

  function editSurfaceProtection(
    protection: SurfaceProtection,
  ) {
    setSurfaceForm({
      naziv:
        protection.naziv,

      cijena:
        protection.cijena,

      tipCijene:
        protection.tipCijene,

      aktivno:
        protection.aktivno ??
        true,

      napomena:
        protection.napomena ??
        "",
    })

    setEditingSurfaceId(
      protection.id ??
        null,
    )
    setShowSurfaceForm(true)
  }

  function cancelSurfaceEdit() {
    setSurfaceForm(
      emptySurfaceProtection,
    )

    setEditingSurfaceId(
      null,
    )
    setShowSurfaceForm(false)
  }

  async function removeSurfaceProtection(
    protection: SurfaceProtection,
  ) {
    if (!protection.id) {
      return
    }

    const confirmed =
      window.confirm(
        `Da li sigurno želiš obrisati "${protection.naziv}"?`,
      )

    if (!confirmed) {
      return
    }

    try {
      await deleteSurfaceProtection(
        protection.id,
      )

      if (
        editingSurfaceId ===
        protection.id
      ) {
        cancelSurfaceEdit()
      }

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri brisanju površinske zaštite:",
        error,
      )

      alert(
        "Greška pri brisanju površinske zaštite.",
      )
    }
  }

  async function toggleSurfaceProtection(
    protection: SurfaceProtection,
  ) {
    if (!protection.id) {
      return
    }

    try {
      await updateSurfaceProtection(
        protection.id,
        {
          aktivno:
            !(
              protection.aktivno ??
              true
            ),
        },
      )

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri promjeni statusa:",
        error,
      )

      alert(
        "Greška pri promjeni statusa.",
      )
    }
  }

  // ==========================================
  // TERMIČKE OBRADE
  // ==========================================

  function handleHeatChange(
    field: keyof HeatTreatment,
    value: string | number | boolean,
  ) {
    setHeatForm(
      (previous) => ({
        ...previous,
        [field]: value,
      }),
    )
  }

  async function saveHeatTreatment() {
    if (!heatForm.naziv.trim()) {
      alert(
        "Unesi naziv termičke obrade.",
      )

      return
    }

    try {
      if (editingHeatId) {
        await updateHeatTreatment(
          editingHeatId,
          {
            naziv:
              heatForm.naziv.trim(),

            cijena:
              Number(
                heatForm.cijena,
              ) || 0,

            tipCijene:
              heatForm.tipCijene,

            aktivno:
              heatForm.aktivno,

            napomena:
              heatForm.napomena ||
              "",
          },
        )

        alert(
          "Termička obrada je uspješno izmijenjena.",
        )
      } else {
        await addHeatTreatment({
          naziv:
            heatForm.naziv.trim(),

          cijena:
            Number(
              heatForm.cijena,
            ) || 0,

          tipCijene:
            heatForm.tipCijene,

          aktivno:
            heatForm.aktivno,

          napomena:
            heatForm.napomena ||
            "",
        })

        alert(
          "Termička obrada je uspješno dodana.",
        )
      }

      setHeatForm(
        emptyHeatTreatment,
      )

      setEditingHeatId(
        null,
      )
      setShowHeatForm(false)

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri spremanju termičke obrade:",
        error,
      )

      alert(
        "Greška pri spremanju termičke obrade.",
      )
    }
  }

  function editHeatTreatment(
    treatment: HeatTreatment,
  ) {
    setHeatForm({
      naziv:
        treatment.naziv,

      cijena:
        treatment.cijena,

      tipCijene:
        treatment.tipCijene,

      aktivno:
        treatment.aktivno ??
        true,

      napomena:
        treatment.napomena ??
        "",
    })

    setEditingHeatId(
      treatment.id ??
        null,
    )
    setShowHeatForm(true)
  }

  function cancelHeatEdit() {
    setHeatForm(
      emptyHeatTreatment,
    )

    setEditingHeatId(
      null,
    )
    setShowHeatForm(false)
  }

  async function removeHeatTreatment(
    treatment: HeatTreatment,
  ) {
    if (!treatment.id) {
      return
    }

    const confirmed =
      window.confirm(
        `Da li sigurno želiš obrisati "${treatment.naziv}"?`,
      )

    if (!confirmed) {
      return
    }

    try {
      await deleteHeatTreatment(
        treatment.id,
      )

      if (
        editingHeatId ===
        treatment.id
      ) {
        cancelHeatEdit()
      }

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri brisanju termičke obrade:",
        error,
      )

      alert(
        "Greška pri brisanju termičke obrade.",
      )
    }
  }

  async function toggleHeatTreatment(
    treatment: HeatTreatment,
  ) {
    if (!treatment.id) {
      return
    }

    try {
      await updateHeatTreatment(
        treatment.id,
        {
          aktivno:
            !(
              treatment.aktivno ??
              true
            ),
        },
      )

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri promjeni statusa:",
        error,
      )

      alert(
        "Greška pri promjeni statusa.",
      )
    }
  }

  // ==========================================
  // OSTALI ZAHVATI
  // ==========================================

  function handleOtherOperationChange(
    field: keyof OtherOperation,
    value: string | number | boolean,
  ) {
    setOtherOperationForm(
      (previous) => ({
        ...previous,
        [field]: value,
      }),
    )
  }

  async function saveOtherOperation() {
    if (!otherOperationForm.naziv.trim()) {
      alert(
        "Unesi naziv ostalog zahvata.",
      )

      return
    }

    try {
      if (editingOtherOperationId) {
        await updateOtherOperation(
          editingOtherOperationId,
          {
            naziv:
              otherOperationForm.naziv.trim(),

            cijena:
              Number(
                otherOperationForm.cijena,
              ) || 0,

            tipCijene:
              otherOperationForm.tipCijene,

            aktivno:
              otherOperationForm.aktivno,

            napomena:
              otherOperationForm.napomena ||
              "",
          },
        )

        alert(
          "Ostali zahvat je uspješno izmijenjen.",
        )
      } else {
        await addOtherOperation({
          naziv:
            otherOperationForm.naziv.trim(),

          cijena:
            Number(
              otherOperationForm.cijena,
            ) || 0,

          tipCijene:
            otherOperationForm.tipCijene,

          aktivno:
            otherOperationForm.aktivno,

          napomena:
            otherOperationForm.napomena ||
            "",
        })

        alert(
          "Ostali zahvat je uspješno dodan.",
        )
      }

      setOtherOperationForm(
        emptyOtherOperation,
      )

      setEditingOtherOperationId(
        null,
      )
      setShowOtherOperationForm(false)

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri spremanju ostalih zahvata:",
        error,
      )

      alert(
        "Greška pri spremanju ostalih zahvata.",
      )
    }
  }

  function editOtherOperation(
    operation: OtherOperation,
  ) {
    setOtherOperationForm({
      naziv:
        operation.naziv,

      cijena:
        operation.cijena,

      tipCijene:
        operation.tipCijene,

      aktivno:
        operation.aktivno ??
        true,

      napomena:
        operation.napomena ??
        "",
    })

    setEditingOtherOperationId(
      operation.id ??
        null,
    )
    setShowOtherOperationForm(true)
  }

  function cancelOtherOperationEdit() {
    setOtherOperationForm(
      emptyOtherOperation,
    )

    setEditingOtherOperationId(
      null,
    )
    setShowOtherOperationForm(false)
  }

  async function removeOtherOperation(
    operation: OtherOperation,
  ) {
    if (!operation.id) {
      return
    }

    const confirmed =
      window.confirm(
        `Da li sigurno želiš obrisati "${operation.naziv}"?`,
      )

    if (!confirmed) {
      return
    }

    try {
      await deleteOtherOperation(
        operation.id,
      )

      if (
        editingOtherOperationId ===
        operation.id
      ) {
        cancelOtherOperationEdit()
      }

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri brisanju ostalih zahvata:",
        error,
      )

      alert(
        "Greška pri brisanju ostalih zahvata.",
      )
    }
  }

  async function toggleOtherOperation(
    operation: OtherOperation,
  ) {
    if (!operation.id) {
      return
    }

    try {
      await updateOtherOperation(
        operation.id,
        {
          aktivno:
            !(
              operation.aktivno ??
              true
            ),
        },
      )

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri promjeni statusa:",
        error,
      )

      alert(
        "Greška pri promjeni statusa.",
      )
    }
  }

  function handleMachiningOperationChange(field: keyof MachiningOperation, value: string | boolean) {
    setMachiningOperationForm((previous) => ({ ...previous, [field]: value }))
  }

  async function saveMachiningOperation() {
    const naziv = machiningOperationForm.naziv.trim()
    if (!naziv) {
      alert(t("Unesi naziv operacije."))
      return
    }

    try {
      const changes = {
        naziv,
        aktivno: machiningOperationForm.aktivno !== false,
        napomena: String(machiningOperationForm.napomena || "").trim(),
      }
      if (editingMachiningOperationId) {
        await updateMachiningOperation(editingMachiningOperationId, changes)
      } else {
        await addMachiningOperation(changes)
      }
      cancelMachiningOperationEdit()
      await loadData()
    } catch (error) {
      console.error("Greška pri spremanju operacije CNC izrade:", error)
      alert(error instanceof Error ? t(error.message) : t("Greška pri spremanju operacije."))
    }
  }

  function editMachiningOperation(operation: MachiningOperation) {
    setMachiningOperationForm({ ...operation })
    setEditingMachiningOperationId(operation.id)
    setShowMachiningOperationForm(true)
  }

  function cancelMachiningOperationEdit() {
    setMachiningOperationForm(emptyMachiningOperation)
    setEditingMachiningOperationId(null)
    setShowMachiningOperationForm(false)
  }

  async function removeMachiningOperation(operation: MachiningOperation) {
    if (!window.confirm(`${t("Da li sigurno želiš obrisati") } "${operation.naziv}"?`)) return
    try {
      await deleteMachiningOperation(operation.id)
      if (editingMachiningOperationId === operation.id) cancelMachiningOperationEdit()
      await loadData()
    } catch (error) {
      console.error("Greška pri brisanju operacije CNC izrade:", error)
      alert(error instanceof Error ? t(error.message) : t("Greška pri brisanju operacije."))
    }
  }

  async function toggleMachiningOperation(operation: MachiningOperation) {
    try {
      await updateMachiningOperation(operation.id, { aktivno: !operation.aktivno })
      await loadData()
    } catch (error) {
      console.error("Greška pri promjeni statusa operacije CNC izrade:", error)
      alert(t("Greška pri promjeni statusa operacije."))
    }
  }

  // ==========================================
  // KUPCI
  // ==========================================

  function handleCustomerChange(
    field: keyof Customer,
    value: string | boolean | number | null,
  ) {
    setCustomerForm(
      (previous) => ({
        ...previous,
        [field]: value,
      }),
    )
  }

  async function saveCustomer() {
    if (!customerForm.naziv.trim()) {
      alert(
        "Unesi naziv kupca.",
      )

      return
    }

    if (customerForm.defaultMarginPercent !== null && customerForm.defaultMarginPercent !== undefined &&
      (!Number.isFinite(customerForm.defaultMarginPercent) || customerForm.defaultMarginPercent < 0 || customerForm.defaultMarginPercent > 200)) {
      alert(t("Marža kupca mora biti između 0% i 200%."))
      return
    }

    try {
      if (editingCustomerId) {
        await updateCustomer(
          editingCustomerId,
          {
            naziv:
              customerForm.naziv.trim(),

            adresa:
              customerForm.adresa?.trim() || "",

            postanskiBroj:
              customerForm.postanskiBroj?.trim() || "",

            grad:
              customerForm.grad?.trim() || "",

            drzava:
              customerForm.drzava?.trim() || "",

            aktivan:
              customerForm.aktivan,

            napomena:
              customerForm.napomena ||
              "",

            defaultMarginPercent:
              customerForm.defaultMarginPercent ?? null,

            defaultTransportIncluded:
              typeof customerForm.defaultTransportIncluded === "boolean"
                ? customerForm.defaultTransportIncluded
                : null,
          },
        )

        alert(
          "Kupac je uspješno izmijenjen.",
        )
      } else {
        await addCustomer({
          naziv:
            customerForm.naziv.trim(),

          adresa:
            customerForm.adresa?.trim() || "",

          postanskiBroj:
            customerForm.postanskiBroj?.trim() || "",

          grad:
            customerForm.grad?.trim() || "",

          drzava:
            customerForm.drzava?.trim() || "",

          aktivan:
            customerForm.aktivan,

          napomena:
            customerForm.napomena ||
            "",

          defaultMarginPercent:
            customerForm.defaultMarginPercent ?? null,

          defaultTransportIncluded:
            typeof customerForm.defaultTransportIncluded === "boolean"
              ? customerForm.defaultTransportIncluded
              : null,
        })

        alert(
          "Kupac je uspješno dodan.",
        )
      }

      setCustomerForm(
        emptyCustomer,
      )

      setEditingCustomerId(
        null,
      )
      setShowCustomerForm(false)

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri spremanju kupca:",
        error,
      )

      alert(
        "Greška pri spremanju kupca.",
      )
    }
  }

  function editCustomer(
    customer: Customer,
  ) {
    setCustomerForm({
      naziv:
        customer.naziv,

      adresa:
        customer.adresa ?? "",

      postanskiBroj:
        customer.postanskiBroj ?? "",

      grad:
        customer.grad ?? "",

      drzava:
        customer.drzava ?? "",

      aktivan:
        customer.aktivan ??
        true,

      napomena:
        customer.napomena ??
        "",

      defaultMarginPercent:
        customer.defaultMarginPercent ?? null,

      defaultTransportIncluded:
        typeof customer.defaultTransportIncluded === "boolean"
          ? customer.defaultTransportIncluded
          : null,
    })

    setEditingCustomerId(
      customer.id ??
        null,
    )
    setShowCustomerForm(true)
  }

  function cancelCustomerEdit() {
    setCustomerForm(
      emptyCustomer,
    )

    setEditingCustomerId(
      null,
    )
    setShowCustomerForm(false)
  }

  async function removeCustomer(
    customer: Customer,
  ) {
    if (!customer.id) {
      return
    }

    const confirmed =
      window.confirm(
        `Da li sigurno želiš obrisati "${customer.naziv}"?`,
      )

    if (!confirmed) {
      return
    }

    try {
      await deleteCustomer(
        customer.id,
      )

      if (
        editingCustomerId ===
        customer.id
      ) {
        cancelCustomerEdit()
      }

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri brisanju kupca:",
        error,
      )

      alert(
        "Greška pri brisanju kupca.",
      )
    }
  }

  async function toggleCustomer(
    customer: Customer,
  ) {
    if (!customer.id) {
      return
    }

    try {
      await updateCustomer(
        customer.id,
        {
          aktivan:
            !(
              customer.aktivan ??
              true
            ),
        },
      )

      await loadData()
    } catch (error) {
      console.error(
        "Greška pri promjeni statusa kupca:",
        error,
      )

      alert(
        "Greška pri promjeni statusa kupca.",
      )
    }
  }

  function showSettingsOverview() {
    if (activeView === "calculation") {
      setGeneralSettings(savedGeneralSettings)
    }

    cancelCustomerEdit()
    cancelSurfaceEdit()
    cancelHeatEdit()
    cancelOtherOperationEdit()
    cancelMachiningOperationEdit()
    setActiveView("overview")
  }

  const normalizedSearch = (query: string, ...values: Array<string | number | undefined>) => {
    const normalizedQuery = query.trim().toLocaleLowerCase()
    return !normalizedQuery || values.some((value) => String(value ?? "").toLocaleLowerCase().includes(normalizedQuery))
  }

  const filteredCustomers = customers.filter((customer) => normalizedSearch(
    customerSearch,
    customer.naziv,
    customer.adresa,
    customer.postanskiBroj,
    customer.grad,
    customer.drzava,
    customer.napomena,
    customer.aktivan === false ? t("Neaktivno") : t("Aktivno"),
  ))
  const filteredSurfaceProtections = surfaceProtections.filter((protection) => normalizedSearch(
    surfaceSearch,
    protection.naziv,
    Number(protection.cijena).toFixed(2),
    protection.tipCijene,
    protection.napomena,
    protection.aktivno === false ? t("Neaktivno") : t("Aktivno"),
  ))
  const filteredHeatTreatments = heatTreatments.filter((treatment) => normalizedSearch(
    heatSearch,
    treatment.naziv,
    Number(treatment.cijena).toFixed(2),
    treatment.tipCijene,
    treatment.napomena,
    treatment.aktivno === false ? t("Neaktivno") : t("Aktivno"),
  ))
  const filteredOtherOperations = otherOperations.filter((operation) => normalizedSearch(
    otherOperationSearch,
    operation.naziv,
    Number(operation.cijena).toFixed(2),
    operation.tipCijene,
    operation.napomena,
    operation.aktivno === false ? t("Neaktivno") : t("Aktivno"),
  ))
  const filteredMachiningOperations = machiningOperations.filter((operation) => normalizedSearch(
    machiningOperationSearch,
    operation.naziv,
    operation.napomena,
    operation.aktivno === false ? t("Neaktivno") : t("Aktivno"),
  ))

  const activeViewTitle = activeView === "calculation"
    ? t("Kalkulacija")
    : activeView === "customers"
      ? t("Kupci")
      : activeView === "surface"
        ? t("Površinske zaštite")
        : activeView === "heat"
          ? t("Termičke obrade")
          : activeView === "machiningOperations"
            ? t("Operacije CNC izrade")
            : t("Ostali zahvati")
  const activeViewDescription = activeView === "calculation"
    ? t("Opće postavke koje se koriste u CNC kalkulaciji.")
    : activeView === "customers"
      ? t("Kupci koji će biti dostupni u novoj ponudi.")
      : activeView === "surface"
        ? t("Zaštite koje će biti dostupne u novoj ponudi.")
        : activeView === "heat"
          ? t("Termičke obrade koje će biti dostupne u novoj ponudi.")
          : activeView === "machiningOperations"
            ? t("Operacije koje se mogu izabrati pri razradi izrade po mašinama.")
            : t("Ostali zahvati koji će biti dostupni u novoj ponudi.")

  if (loading) {
    return (
      <div className="settings-page">
        <div className="settings-shell">
          <header className="settings-header">
            <div><h1>{t("Postavke")}</h1><p>{t("Upravljanje CNC kalkulacijom i bazom podataka")}</p></div>
          </header>
          <div className="settings-loading">{t("Učitavanje...")}</div>
        </div>
      </div>
    )
  }

  return (
    <div className="settings-page">
      <div className="settings-shell">
        <header className="settings-header">
          {activeView === "overview" ? (
            <div className="settings-page-heading">
              <div><h1>{t("Postavke")}</h1><p>{t("Upravljanje CNC kalkulacijom i bazom podataka")}</p></div>
              <span className="settings-admin-badge">{t("Administrator")}</span>
            </div>
          ) : (
            <div className="settings-detail-heading">
              <button className="settings-back-button" onClick={showSettingsOverview}>← {t("Sve postavke")}</button>
              <h1>{activeViewTitle}</h1>
              <p>{activeViewDescription}</p>
            </div>
          )}
        </header>

        {activeView === "overview" && (
          <>
            <section className="settings-overview-calculation">
              <h2>{t("Kalkulacija")}</h2>
              <div className="settings-summary-grid">
                <div className="settings-summary-item"><span>{t("Transport")}</span><strong>{Number(generalSettings.transportPricePerKg).toFixed(2)} €</strong><small>/ kg</small></div>
                <div className="settings-summary-item"><span>{t("Cijena Ensata")}</span><strong>{Number(generalSettings.ensatPricePerPiece).toFixed(2)} €</strong><small>/ komad</small></div>
                <div className="settings-summary-item"><span>{t("Podrazumijevana marža")}</span><strong>{Number(generalSettings.defaultMarginPercent).toFixed(0)}%</strong><small>{t("Nove ponude")}</small></div>
              </div>
              <div className="settings-overview-actions"><button className="settings-calculation-button" onClick={() => setActiveView("calculation")}>{t("Postavke kalkulacije")}</button></div>
            </section>

            <section className="settings-overview-database">
              <h2>{t("Baza podataka")}</h2>
              <div className="settings-category-grid">
                <button className="settings-category-card" onClick={() => setActiveView("customers")}>
                  <span className="settings-category-icon" aria-hidden="true">♙</span><span className="settings-category-count">{customers.length}</span>
                  <strong>{t("Kupci")}</strong><span>{t("Upravljanje kupcima")}</span><small>{t("Pretraga, adrese i statusi")}</small>
                </button>
                <button className="settings-category-card" onClick={() => setActiveView("surface")}>
                  <span className="settings-category-icon" aria-hidden="true">◇</span><span className="settings-category-count">{surfaceProtections.length}</span>
                  <strong>{t("Površinske zaštite")}</strong><span>{t("Usluge i cijene")}</span><small>{t("Cijene po kg ili komadu")}</small>
                </button>
                <button className="settings-category-card" onClick={() => setActiveView("heat")}>
                  <span className="settings-category-icon" aria-hidden="true">♨</span><span className="settings-category-count">{heatTreatments.length}</span>
                  <strong>{t("Termičke obrade")}</strong><span>{t("Usluge i cijene")}</span><small>{t("Cijene i jedinice obračuna")}</small>
                </button>
                <button className="settings-category-card" onClick={() => setActiveView("machiningOperations")}>
                  <span className="settings-category-icon" aria-hidden="true">☷</span><span className="settings-category-count">{machiningOperations.length}</span>
                  <strong>{t("Operacije CNC izrade")}</strong><span>{t("Razrada po mašinama")}</span><small>{t("Nazivi operacija za kalkulaciju")}</small>
                </button>
                <button className="settings-category-card" onClick={() => setActiveView("other")}>
                  <span className="settings-category-icon" aria-hidden="true">⚒</span><span className="settings-category-count">{otherOperations.length}</span>
                  <strong>{t("Ostali zahvati")}</strong><span>{t("Dodatne usluge")}</span><small>{t("Cijene i jedinice obračuna")}</small>
                </button>
              </div>
            </section>
          </>
        )}

        {activeView === "calculation" && (
          <section className="settings-detail-card settings-calculation-detail">
            <div className="settings-detail-card-heading"><div><h2>{t("Kalkulacija")}</h2><p>{activeViewDescription}</p></div></div>
            <div className="settings-calculation-form">
              <div className="settings-calculation-grid">
                <label>{t("Transport")}<input type="number" min="0" step="0.01" value={generalSettings.transportPricePerKg} onChange={(event) => setGeneralSettings((previous) => ({ ...previous, transportPricePerKg: Number(event.target.value) || 0 }))} /><small>€/kg</small></label>
                <label>{t("Cijena Ensata")}<input type="number" min="0" step="0.01" value={generalSettings.ensatPricePerPiece} onChange={(event) => setGeneralSettings((previous) => ({ ...previous, ensatPricePerPiece: Number(event.target.value) || 0 }))} /><small>€/komad</small></label>
                <label>{t("Podrazumijevana marža (%)")}<input type="number" min="0" max="200" step="0.5" value={generalSettings.defaultMarginPercent} onChange={(event) => setGeneralSettings((previous) => ({ ...previous, defaultMarginPercent: Math.min(200, Math.max(0, Number(event.target.value) || 0)) }))} /><small>%</small></label>
              </div>
              <div className="settings-form-actions">
                <button className="primary-button" onClick={saveGeneralSettings} disabled={settingsSaving}>{settingsSaving ? t("Spremanje...") : t("Sačuvaj postavke")}</button>
                <button className="secondary-button" onClick={showSettingsOverview}>{t("Odustani")}</button>
              </div>
            </div>
          </section>
        )}

        {activeView === "customers" && (
          <section className="settings-detail-card">
            <div className="settings-detail-card-heading">
              <div><h2>{t("Kupci")}</h2><p>{activeViewDescription}</p></div>
              <div className="settings-section-tools"><span className="settings-count">{customers.length} {t("kupaca")}</span><button className="primary-button" onClick={() => { cancelCustomerEdit(); setShowCustomerForm(true) }}>{t("Dodaj kupca")}</button></div>
            </div>
            <label className="settings-search"><span>{t("Pretraga")}</span><input type="search" value={customerSearch} placeholder={t("Pretraga")} onChange={(event) => setCustomerSearch(event.target.value)} /></label>
            {(showCustomerForm || editingCustomerId) && (
              <div className="settings-form">
                <div className="settings-form-grid settings-customer-form-grid">
                  <label>{t("Naziv kupca")}<input type="text" value={customerForm.naziv} placeholder={t("npr. Trendy Germany")} onChange={(event) => handleCustomerChange("naziv", event.target.value)} /></label>
                  <label>{t("Ulica i broj")}<input type="text" value={customerForm.adresa ?? ""} placeholder={t("npr. Kaiserstrasse 150")} onChange={(event) => handleCustomerChange("adresa", event.target.value)} /></label>
                  <label>{t("Poštanski broj")}<input type="text" value={customerForm.postanskiBroj ?? ""} placeholder={t("npr. 51643")} onChange={(event) => handleCustomerChange("postanskiBroj", event.target.value)} /></label>
                  <label>{t("Grad")}<input type="text" value={customerForm.grad ?? ""} placeholder={t("npr. Gummersbach")} onChange={(event) => handleCustomerChange("grad", event.target.value)} /></label>
                  <label>{t("Država")}<input type="text" value={customerForm.drzava ?? ""} placeholder={t("npr. Njemačka")} onChange={(event) => handleCustomerChange("drzava", event.target.value)} /></label>
                  <label className="settings-checkbox"><input type="checkbox" checked={customerForm.aktivan ?? true} onChange={(event) => handleCustomerChange("aktivan", event.target.checked)} />{t("Aktivno")}</label>
                </div>
                <div className="settings-customer-defaults">
                  <div className="settings-customer-defaults-heading">
                    <strong>{t("Podrazumijevane postavke ponude")}</strong>
                    <small>{t("Ove vrijednosti se automatski primjenjuju nakon odabira kupca. Mogu se promijeniti po poziciji.")}</small>
                  </div>
                  <div className="settings-customer-defaults-grid">
                    <label>{t("Marža za ovog kupca (%)")}<input type="number" min="0" max="200" step="0.5" value={customerForm.defaultMarginPercent ?? ""} placeholder={t("Opća marža")} onChange={(event) => handleCustomerChange("defaultMarginPercent", event.target.value === "" ? null : Number(event.target.value))} /><small>{t("Prazno koristi maržu iz općih postavki.")}</small></label>
                    <label>{t("Transport kod novih ponuda")}<select value={typeof customerForm.defaultTransportIncluded === "boolean" ? customerForm.defaultTransportIncluded ? "included" : "excluded" : "inherit"} onChange={(event) => handleCustomerChange("defaultTransportIncluded", event.target.value === "inherit" ? null : event.target.value === "included")}><option value="inherit">{t("Standardno (sa transportom)")}</option><option value="included">{t("Sa transportom")}</option><option value="excluded">{t("Bez transporta")}</option></select></label>
                  </div>
                </div>
                <label className="settings-note">{t("Napomena")}<input type="text" value={customerForm.napomena ?? ""} placeholder={t("Opcionalna napomena")} onChange={(event) => handleCustomerChange("napomena", event.target.value)} /></label>
                <div className="settings-form-actions"><button className="primary-button" onClick={saveCustomer}>{editingCustomerId ? t("Sačuvaj izmjene") : t("Dodaj kupca")}</button><button className="secondary-button" onClick={cancelCustomerEdit}>{t("Odustani")}</button></div>
              </div>
            )}
            <div className="settings-table-wrapper"><table className="settings-table">
              <thead><tr><th>{t("Naziv")}</th><th>{t("Adresa")}</th><th>{t("Status")}</th><th>{t("Napomena")}</th><th>{t("Postavke ponude")}</th><th>{t("Akcije")}</th></tr></thead>
              <tbody>{filteredCustomers.length === 0 ? <tr><td colSpan={6} className="empty-row">{customers.length === 0 ? t("Nema unesenih kupaca.") : t("Nema rezultata")}</td></tr> : filteredCustomers.map((customer) => (
                <tr key={customer.id}><td><strong>{customer.naziv}</strong></td><td className="settings-address-cell"><span>{customer.adresa || "-"}</span><span>{[customer.postanskiBroj, customer.grad].filter(Boolean).join(" ")}</span><span>{customer.drzava || ""}</span></td>
                  <td><span className={`settings-status-pill ${customer.aktivan === false ? "is-inactive" : "is-active"}`}>{customer.aktivan === false ? t("Neaktivno") : t("Aktivno")}</span></td><td>{customer.napomena || "-"}</td><td className="settings-customer-defaults-cell"><span>{typeof customer.defaultMarginPercent === "number" ? `${customer.defaultMarginPercent}%` : t("Opća marža")}</span><span>{typeof customer.defaultTransportIncluded === "boolean" ? customer.defaultTransportIncluded ? t("Sa transportom") : t("Bez transporta") : t("Standardno")}</span></td>
                  <td className="actions-cell"><button className="secondary-button" onClick={() => editCustomer(customer)}>{t("Uredi")}</button><button className={customer.aktivan === false ? "activate-button" : "secondary-button"} onClick={() => toggleCustomer(customer)}>{customer.aktivan === false ? t("Aktiviraj") : t("Deaktiviraj")}</button><button className="danger-button" onClick={() => removeCustomer(customer)}>{t("Obriši")}</button></td>
                </tr>
              ))}</tbody>
            </table></div>
          </section>
        )}

        {activeView === "surface" && (
          <section className="settings-detail-card">
            <div className="settings-detail-card-heading"><div><h2>{t("Površinske zaštite")}</h2><p>{activeViewDescription}</p></div><div className="settings-section-tools"><span className="settings-count">{surfaceProtections.length} {t("stavki")}</span><button className="primary-button" onClick={() => { cancelSurfaceEdit(); setShowSurfaceForm(true) }}>{t("Dodaj zaštitu")}</button></div></div>
            <label className="settings-search"><span>{t("Pretraga")}</span><input type="search" value={surfaceSearch} placeholder={t("Pretraga")} onChange={(event) => setSurfaceSearch(event.target.value)} /></label>
            {(showSurfaceForm || editingSurfaceId) && <div className="settings-form">
              <div className="settings-form-grid"><label>{t("Naziv")}<input type="text" value={surfaceForm.naziv} placeholder={t("npr. Bruniranje")} onChange={(event) => handleSurfaceChange("naziv", event.target.value)} /></label><label>{t("Cijena")}<input type="number" min="0" step="0.01" value={surfaceForm.cijena} onChange={(event) => handleSurfaceChange("cijena", Number(event.target.value))} /></label>
                <label>{t("Tip cijene")}<select value={surfaceForm.tipCijene} onChange={(event) => handleSurfaceChange("tipCijene", event.target.value as PriceType)}><option value="komad">€/komad</option><option value="kg">€/kg</option><option value="fiksno">{t("Fiksna cijena")}</option></select></label><label className="settings-checkbox"><input type="checkbox" checked={surfaceForm.aktivno ?? true} onChange={(event) => handleSurfaceChange("aktivno", event.target.checked)} />{t("Aktivno")}</label>
              </div><label className="settings-note">{t("Napomena")}<input type="text" value={surfaceForm.napomena ?? ""} placeholder={t("Opcionalna napomena")} onChange={(event) => handleSurfaceChange("napomena", event.target.value)} /></label><div className="settings-form-actions"><button className="primary-button" onClick={saveSurfaceProtection}>{editingSurfaceId ? t("Sačuvaj izmjene") : t("Dodaj zaštitu")}</button><button className="secondary-button" onClick={cancelSurfaceEdit}>{t("Odustani")}</button></div>
            </div>}
            <div className="settings-table-wrapper"><table className="settings-table"><thead><tr><th>{t("Naziv")}</th><th>{t("Cijena")}</th><th>{t("Tip cijene")}</th><th>{t("Status")}</th><th>{t("Napomena")}</th><th>{t("Akcije")}</th></tr></thead>
              <tbody>{filteredSurfaceProtections.length === 0 ? <tr><td colSpan={6} className="empty-row">{surfaceProtections.length === 0 ? t("Nema unesenih površinskih zaštita.") : t("Nema rezultata")}</td></tr> : filteredSurfaceProtections.map((protection) => <tr key={protection.id}><td><strong>{protection.naziv}</strong></td><td>{Number(protection.cijena).toFixed(2)} €</td><td>{protection.tipCijene === "komad" ? "€/komad" : protection.tipCijene === "kg" ? "€/kg" : t("Fiksno")}</td><td><button className={`status-button ${protection.aktivno === false ? "status-inactive" : "status-active"}`} onClick={() => toggleSurfaceProtection(protection)}>{protection.aktivno === false ? t("Neaktivno") : t("Aktivno")}</button></td><td>{protection.napomena || "-"}</td><td className="actions-cell"><button className="secondary-button" onClick={() => editSurfaceProtection(protection)}>{t("Uredi")}</button><button className="danger-button" onClick={() => removeSurfaceProtection(protection)}>{t("Obriši")}</button></td></tr>)}</tbody>
            </table></div>
          </section>
        )}

        {activeView === "heat" && (
          <section className="settings-detail-card">
            <div className="settings-detail-card-heading"><div><h2>{t("Termičke obrade")}</h2><p>{activeViewDescription}</p></div><div className="settings-section-tools"><span className="settings-count">{heatTreatments.length} {t("stavki")}</span><button className="primary-button" onClick={() => { cancelHeatEdit(); setShowHeatForm(true) }}>{t("Dodaj obradu")}</button></div></div>
            <label className="settings-search"><span>{t("Pretraga")}</span><input type="search" value={heatSearch} placeholder={t("Pretraga")} onChange={(event) => setHeatSearch(event.target.value)} /></label>
            {(showHeatForm || editingHeatId) && <div className="settings-form">
              <div className="settings-form-grid"><label>{t("Naziv")}<input type="text" value={heatForm.naziv} placeholder={t("npr. Kaljenje")} onChange={(event) => handleHeatChange("naziv", event.target.value)} /></label><label>{t("Cijena")}<input type="number" min="0" step="0.01" value={heatForm.cijena} onChange={(event) => handleHeatChange("cijena", Number(event.target.value))} /></label>
                <label>{t("Tip cijene")}<select value={heatForm.tipCijene} onChange={(event) => handleHeatChange("tipCijene", event.target.value as PriceType)}><option value="komad">€/komad</option><option value="kg">€/kg</option><option value="fiksno">{t("Fiksna cijena")}</option></select></label><label className="settings-checkbox"><input type="checkbox" checked={heatForm.aktivno ?? true} onChange={(event) => handleHeatChange("aktivno", event.target.checked)} />{t("Aktivno")}</label>
              </div><label className="settings-note">{t("Napomena")}<input type="text" value={heatForm.napomena ?? ""} placeholder={t("Opcionalna napomena")} onChange={(event) => handleHeatChange("napomena", event.target.value)} /></label><div className="settings-form-actions"><button className="primary-button" onClick={saveHeatTreatment}>{editingHeatId ? t("Sačuvaj izmjene") : t("Dodaj obradu")}</button><button className="secondary-button" onClick={cancelHeatEdit}>{t("Odustani")}</button></div>
            </div>}
            <div className="settings-table-wrapper"><table className="settings-table"><thead><tr><th>{t("Naziv")}</th><th>{t("Cijena")}</th><th>{t("Tip cijene")}</th><th>{t("Status")}</th><th>{t("Napomena")}</th><th>{t("Akcije")}</th></tr></thead>
              <tbody>{filteredHeatTreatments.length === 0 ? <tr><td colSpan={6} className="empty-row">{heatTreatments.length === 0 ? t("Nema unesenih termičkih obrada.") : t("Nema rezultata")}</td></tr> : filteredHeatTreatments.map((treatment) => <tr key={treatment.id}><td><strong>{treatment.naziv}</strong></td><td>{Number(treatment.cijena).toFixed(2)} €</td><td>{treatment.tipCijene === "komad" ? "€/komad" : treatment.tipCijene === "kg" ? "€/kg" : t("Fiksno")}</td><td><button className={`status-button ${treatment.aktivno === false ? "status-inactive" : "status-active"}`} onClick={() => toggleHeatTreatment(treatment)}>{treatment.aktivno === false ? t("Neaktivno") : t("Aktivno")}</button></td><td>{treatment.napomena || "-"}</td><td className="actions-cell"><button className="secondary-button" onClick={() => editHeatTreatment(treatment)}>{t("Uredi")}</button><button className="danger-button" onClick={() => removeHeatTreatment(treatment)}>{t("Obriši")}</button></td></tr>)}</tbody>
            </table></div>
          </section>
        )}

        {activeView === "machiningOperations" && (
          <section className="settings-detail-card">
            <div className="settings-detail-card-heading">
              <div><h2>{t("Operacije CNC izrade")}</h2><p>{activeViewDescription}</p></div>
              <div className="settings-section-tools">
                <span className="settings-count">{machiningOperations.length} {t("stavki")}</span>
                <button className="primary-button" onClick={() => { cancelMachiningOperationEdit(); setShowMachiningOperationForm(true) }}>{t("Dodaj operaciju")}</button>
              </div>
            </div>
            <label className="settings-search"><span>{t("Pretraga")}</span><input type="search" value={machiningOperationSearch} placeholder={t("Pretraga")} onChange={(event) => setMachiningOperationSearch(event.target.value)} /></label>
            {(showMachiningOperationForm || editingMachiningOperationId) && (
              <div className="settings-form">
                <div className="settings-form-grid settings-machining-operation-form-grid">
                  <label>{t("Naziv operacije")}<input type="text" value={machiningOperationForm.naziv} placeholder={t("npr. Rezanje, Bušenje, Glodanje")} onChange={(event) => handleMachiningOperationChange("naziv", event.target.value)} /></label>
                  <label className="settings-checkbox"><input type="checkbox" checked={machiningOperationForm.aktivno !== false} onChange={(event) => handleMachiningOperationChange("aktivno", event.target.checked)} />{t("Aktivno")}</label>
                </div>
                <label className="settings-note">{t("Napomena")}<input type="text" value={machiningOperationForm.napomena || ""} placeholder={t("Opcionalna napomena")} onChange={(event) => handleMachiningOperationChange("napomena", event.target.value)} /></label>
                <div className="settings-form-actions">
                  <button className="primary-button" onClick={saveMachiningOperation}>{editingMachiningOperationId ? t("Sačuvaj izmjene") : t("Dodaj operaciju")}</button>
                  <button className="secondary-button" onClick={cancelMachiningOperationEdit}>{t("Odustani")}</button>
                </div>
              </div>
            )}
            <div className="settings-table-wrapper"><table className="settings-table">
              <thead><tr><th>{t("Naziv operacije")}</th><th>{t("Status")}</th><th>{t("Napomena")}</th><th>{t("Akcije")}</th></tr></thead>
              <tbody>
                {filteredMachiningOperations.length === 0
                  ? <tr><td colSpan={4} className="empty-row">{machiningOperations.length === 0 ? t("Nema definisanih operacija CNC izrade.") : t("Nema rezultata")}</td></tr>
                  : filteredMachiningOperations.map((operation) => (
                    <tr key={operation.id}>
                      <td><strong>{operation.naziv}</strong></td>
                      <td><button className={`status-button ${operation.aktivno === false ? "status-inactive" : "status-active"}`} onClick={() => toggleMachiningOperation(operation)}>{operation.aktivno === false ? t("Neaktivno") : t("Aktivno")}</button></td>
                      <td>{operation.napomena || "-"}</td>
                      <td className="actions-cell"><button className="secondary-button" onClick={() => editMachiningOperation(operation)}>{t("Uredi")}</button><button className="danger-button" onClick={() => removeMachiningOperation(operation)}>{t("Obriši")}</button></td>
                    </tr>
                  ))}
              </tbody>
            </table></div>
          </section>
        )}

        {activeView === "other" && (
          <section className="settings-detail-card">
            <div className="settings-detail-card-heading"><div><h2>{t("Ostali zahvati")}</h2><p>{activeViewDescription}</p></div><div className="settings-section-tools"><span className="settings-count">{otherOperations.length} {t("stavki")}</span><button className="primary-button" onClick={() => { cancelOtherOperationEdit(); setShowOtherOperationForm(true) }}>{t("Dodaj zahvat")}</button></div></div>
            <label className="settings-search"><span>{t("Pretraga")}</span><input type="search" value={otherOperationSearch} placeholder={t("Pretraga")} onChange={(event) => setOtherOperationSearch(event.target.value)} /></label>
            {(showOtherOperationForm || editingOtherOperationId) && <div className="settings-form">
              <div className="settings-form-grid"><label>{t("Naziv")}<input type="text" value={otherOperationForm.naziv} placeholder={t("npr. Peglanje, pjeskarenje, staklarenje")} onChange={(event) => handleOtherOperationChange("naziv", event.target.value)} /></label><label>{t("Cijena")}<input type="number" min="0" step="0.01" value={otherOperationForm.cijena} onChange={(event) => handleOtherOperationChange("cijena", Number(event.target.value))} /></label>
                <label>{t("Tip cijene")}<select value={otherOperationForm.tipCijene} onChange={(event) => handleOtherOperationChange("tipCijene", event.target.value as PriceType)}><option value="komad">€/komad</option><option value="kg">€/kg</option><option value="fiksno">{t("Fiksna cijena")}</option></select></label><label className="settings-checkbox"><input type="checkbox" checked={otherOperationForm.aktivno ?? true} onChange={(event) => handleOtherOperationChange("aktivno", event.target.checked)} />{t("Aktivno")}</label>
              </div><label className="settings-note">{t("Napomena")}<input type="text" value={otherOperationForm.napomena ?? ""} placeholder={t("Opcionalna napomena")} onChange={(event) => handleOtherOperationChange("napomena", event.target.value)} /></label><div className="settings-form-actions"><button className="primary-button" onClick={saveOtherOperation}>{editingOtherOperationId ? t("Sačuvaj izmjene") : t("Dodaj zahvat")}</button><button className="secondary-button" onClick={cancelOtherOperationEdit}>{t("Odustani")}</button></div>
            </div>}
            <div className="settings-table-wrapper"><table className="settings-table"><thead><tr><th>{t("Naziv")}</th><th>{t("Cijena")}</th><th>{t("Tip cijene")}</th><th>{t("Status")}</th><th>{t("Napomena")}</th><th>{t("Akcije")}</th></tr></thead>
              <tbody>{filteredOtherOperations.length === 0 ? <tr><td colSpan={6} className="empty-row">{otherOperations.length === 0 ? t("Nema unesenih ostalih zahvata.") : t("Nema rezultata")}</td></tr> : filteredOtherOperations.map((operation) => <tr key={operation.id}><td><strong>{operation.naziv}</strong></td><td>{Number(operation.cijena).toFixed(2)} €</td><td>{operation.tipCijene === "komad" ? "€/komad" : operation.tipCijene === "kg" ? "€/kg" : t("Fiksno")}</td><td><button className={`status-button ${operation.aktivno === false ? "status-inactive" : "status-active"}`} onClick={() => toggleOtherOperation(operation)}>{operation.aktivno === false ? t("Neaktivno") : t("Aktivno")}</button></td><td>{operation.napomena || "-"}</td><td className="actions-cell"><button className="secondary-button" onClick={() => editOtherOperation(operation)}>{t("Uredi")}</button><button className="danger-button" onClick={() => removeOtherOperation(operation)}>{t("Obriši")}</button></td></tr>)}</tbody>
            </table></div>
          </section>
        )}
      </div>
    </div>
  )
}
export default Settings
