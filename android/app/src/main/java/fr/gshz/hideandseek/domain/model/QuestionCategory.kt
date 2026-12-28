package fr.gshz.hideandseek.domain.model

enum class QuestionCategory(val wireValue: String) {
    Radar("radar"),
    Thermometer("thermometer"),
    Matching("matching"),
    Measuring("measuring"),
    Tentacles("tentacles"),
    Photos("photos"),
    Weather("weather"),
    ;

    /** Photo and weather answers cannot be simulated on the map. */
    val hasPreview: Boolean get() = this != Photos && this != Weather

    companion object {
        fun fromWireValue(value: String): QuestionCategory? = entries.firstOrNull { it.wireValue == value }
    }
}
